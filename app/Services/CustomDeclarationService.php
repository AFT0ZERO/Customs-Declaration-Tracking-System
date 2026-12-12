<?php

namespace App\Services;

use App\Http\Requests\StoreBulkCustomDeclarationRequest;
use App\Http\Requests\StoreCustomDeclarationRequest;
use App\Http\Requests\UpdateCustomDeclarationRequest;
use App\Models\CustomDeclaration;
use App\Repositories\CustomDeclarationRepository;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CustomDeclarationService
{
    public function __construct(
        private readonly CustomDeclarationRepository $repository
    ) {}

    private function normalizeDeclarationNumber(?string $declarationNumber): string | null
    {
        if (strlen($declarationNumber) > 17) {
            $res = "";
            $declarationNumber = substr($declarationNumber, 17);
            
            for ($i = 0; $i < strlen($declarationNumber); ++$i) {
            if ($declarationNumber[$i] == '0') {
                continue;
            }
            $res .= $declarationNumber[$i];
        }
        
        return $res;
        }
        
        return $declarationNumber;
    }
    // ──────────────────────────────────────────────────────────────────────────
    //  index
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Distinct declaration years available for the year filter.
     */
    public function getAvailableYears(bool $trashed = false): array
    {
        return $this->repository->distinctYears($trashed);
    }

    /**
     * Build and return a paginated list of active declarations.
     *
     * Handles search-normalisation (>17 chars → substr) and
     * sort-column whitelist enforcement.
     */
    public function getPaginatedDeclarations(
        ?string $searchInput,
        array   $filters   = [],
        string  $sort      = 'created_at',
        string  $direction = 'desc'
    ): LengthAwarePaginator {
        // Normalise the search terms
        $searchArray = [];
        if (!empty($searchInput)) {
            $parts = preg_split('/\s+/', trim($searchInput));
            foreach ($parts as $part) {
                if (trim($part) !== '') {
                    $searchArray[] = $this->normalizeDeclarationNumber(trim($part));
                }
            }
        } else {
            $searchArray = null;
        }
        
        // Whitelist sort column to prevent SQL injection
        $allowedSortColumns = ['declaration_number', 'declaration_type', 'status', 'created_at', 'updated_at', 'year'];
        if (!in_array($sort, $allowedSortColumns)) {
            $sort = 'created_at';
        }

        return $this->repository->paginateActive($searchArray, $filters, $sort, $direction);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  search stats
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Summary of a declaration-number search: how many numbers were searched,
     * how many records came back, and which searched numbers matched nothing
     * (with the active filters applied, across all pages).
     *
     * Returns null when no search was performed.
     *
     * @return array{input: int, output: int, not_found: array<int, string>}|null
     */
    public function getSearchStats(?string $searchInput, array $filters, int $total, bool $trashed = false): ?array
    {
        if (empty($searchInput) || trim($searchInput) === '') {
            return null;
        }

        // Map each typed term to its normalised form (as used by the query)
        $terms = [];
        foreach (preg_split('/\s+/', trim($searchInput)) as $part) {
            $part = trim($part);
            if ($part !== '' && ! array_key_exists($part, $terms)) {
                $terms[$part] = (string) $this->normalizeDeclarationNumber($part);
            }
        }

        $matched  = $this->repository->matchedNumbers(array_values(array_unique($terms)), $filters, $trashed);
        $notFound = array_keys(array_filter($terms, fn ($normalised) => ! in_array($normalised, $matched, true)));

        return [
            'input'     => count($terms),
            'output'    => $total,
            'not_found' => array_values(array_map('strval', $notFound)),
        ];
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  store
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Validate (already done by FormRequest), normalise the declaration number,
     * persist the new declaration, write the initial history entry, and
     * soft-delete immediately when the status is the archive status.
     */
    public function createDeclaration(StoreCustomDeclarationRequest $request, int $userId): CustomDeclaration
    {
        // Normalise the declaration number
        $declarationNumber = $request->declaration_number;
        $declarationNumber = $this->normalizeDeclarationNumber($declarationNumber);

        // Persist the declaration
        $declaration = $this->repository->create([
            'declaration_number' => $declarationNumber,
            'declaration_type'   => $request->declaration_type,
            'year'               => $request->year,
            'status'             => $request->status,
        ]);

        // Record the initial history entry
        $this->repository->createHistory([
            'user_id'        => $userId,
            'declaration_id' => $declaration->id,
            'action'         => $request->status,
            'description'    => $request->description ?? 'لا يوجد',
        ]);

        // Archive immediately if the status demands it
        if ($declaration->status === 'العقبة الارشيف') {
            $this->repository->delete($declaration);
        }

        return $declaration;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  storeBulk
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Create many declarations sharing the same type, year, status and notes.
     *
     * Numbers that already exist for the same type + year (active or archived)
     * are skipped rather than failing the whole batch.
     *
     * @return array{created: array<int, string>, skipped: array<int, string>}
     */
    public function createDeclarationsBulk(StoreBulkCustomDeclarationRequest $request, int $userId): array
    {
        $type   = $request->declaration_type;
        $year   = (int) $request->year;
        $status = $request->status;

        // Normalise every number the same way single-create does, then de-duplicate
        $numbers = array_values(array_unique(array_map(
            fn ($n) => (string) $this->normalizeDeclarationNumber($n),
            $request->numbers()
        )));
        $numbers = array_values(array_filter($numbers, fn ($n) => $n !== ''));

        $existing = $this->repository->existingNumbers($numbers, $type, $year);
        $toCreate = array_values(array_diff($numbers, $existing));

        DB::transaction(function () use ($toCreate, $type, $year, $status, $request, $userId) {
            foreach ($toCreate as $number) {
                $declaration = $this->repository->create([
                    'declaration_number' => $number,
                    'declaration_type'   => $type,
                    'year'               => $year,
                    'status'             => $status,
                ]);

                $this->repository->createHistory([
                    'user_id'        => $userId,
                    'declaration_id' => $declaration->id,
                    'action'         => $status,
                    'description'    => $request->description ?? 'لا يوجد',
                ]);

                if ($status === 'العقبة الارشيف') {
                    $this->repository->delete($declaration);
                }
            }
        });

        return ['created' => $toCreate, 'skipped' => array_values($existing)];
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  updateStatus
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Apply changes to an existing declaration.
     *
     * Returns true when at least one field changed (so the controller can
     * redirect with the right flash message), false otherwise.
     */
    public function updateDeclaration(
        UpdateCustomDeclarationRequest $request,
        int $id,
        int $userId
    ): bool {
        $declaration = $this->repository->findOrFail($id);
        $hasChanges  = false;

        if ($declaration->declaration_number !== $request->editNumber) {
            $declaration->declaration_number = $request->editNumber;
            $hasChanges = true;
        }

        if ($declaration->declaration_type !== $request->declaration_type) {
            $declaration->declaration_type = $request->declaration_type;
            $hasChanges = true;
        }

        if ($declaration->year != $request->year) {
            $declaration->year = $request->year;
            $hasChanges = true;
        }

        if ($declaration->status !== $request->status) {
            $declaration->status = $request->status;
            $hasChanges = true;

            // Archive immediately when the new status demands it
            if ($request->status === 'العقبة الارشيف') {
                $this->repository->delete($declaration);
            }

            // Record the status-change history
            $this->repository->createHistory([
                'user_id'        => $userId,
                'declaration_id' => $declaration->id,
                'action'         => $request->status,
                'description'    => $request->editDescription ?? 'لا يوجد',
            ]);
        }

        if ($hasChanges) {
            $this->repository->save($declaration);
        }

        return $hasChanges;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  massUpdateDeclarations
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Update the status of multiple declarations at once.
     */
    public function massUpdateDeclarations(array $ids, string $status, ?string $description, int $userId): int
    {
        $updatedCount = 0;

        foreach ($ids as $id) {
            $declaration = $this->repository->findOrFail($id);
            
            if ($declaration->status !== $status) {
                $declaration->status = $status;
                
                // Record the status-change history
                $this->repository->createHistory([
                    'user_id'        => $userId,
                    'declaration_id' => $declaration->id,
                    'action'         => $status,
                    'description'    => $description ?? 'لا يوجد',
                ]);

                // Archive immediately when the new status demands it
                if ($status === 'العقبة الارشيف') {
                    $this->repository->delete($declaration);
                }

                $this->repository->save($declaration);
                $updatedCount++;
            }
        }

        return $updatedCount;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  showHistory
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Return the declaration (including soft-deleted) together with its history.
     *
     * @return array{declaration: CustomDeclaration, history: Collection}
     */
    public function getDeclarationWithHistory(int $id): array
    {
        $declaration = $this->repository->findWithTrashedOrFail($id);
        $history     = $this->repository->getHistory($declaration);

        Carbon::setLocale('ar');

        return compact('declaration', 'history');
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  showRestore
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Return the paginated list of soft-deleted declarations plus the
     * normalised search string (for re-populating the search input).
     *
     * @return array{declarations: LengthAwarePaginator, search: string|null}
     */
    public function getTrashedDeclarations(
        ?string $searchInput,
        array   $filters   = [],
        string  $sort      = 'created_at',
        string  $direction = 'desc'
    ): array {
        $searchArray = [];
        if (!empty($searchInput)) {
            $parts = preg_split('/\s+/', trim($searchInput));
            foreach ($parts as $part) {
                if (trim($part) !== '') {
                    $searchArray[] = $this->normalizeDeclarationNumber(trim($part));
                }
            }
        } else {
            $searchArray = null;
        }

        // Whitelist sort column to prevent SQL injection
        $allowedSortColumns = ['declaration_number', 'declaration_type', 'status', 'created_at', 'updated_at', 'year'];
        if (!in_array($sort, $allowedSortColumns)) {
            $sort = 'created_at';
        }

        $declarations = $this->repository->paginateTrashed($searchArray, $filters, $sort, $direction);
        $search = $searchInput;

        return compact('declarations', 'search');
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  restore
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Restore a soft-deleted declaration.
     */
    public function restoreDeclaration(int $id): void
    {
        $declaration = $this->repository->findTrashed($id);
        if ($declaration) {
            $this->repository->restore($declaration);
        }
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  massRestoreDeclarations
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Restore multiple soft-deleted declarations at once.
     */
    public function massRestoreDeclarations(array $ids): int
    {
        $restoredCount = 0;

        foreach ($ids as $id) {
            $declaration = $this->repository->findTrashed($id);
            if ($declaration) {
                $this->repository->restore($declaration);
                $restoredCount++;
            }
        }

        return $restoredCount;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  forceDelete
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Permanently delete a declaration (including related history records).
     * Admin only operation.
     */
    public function forceDeleteDeclaration(int $id): void
    {
        $declaration = $this->repository->findWithTrashedOrFail($id);
        $this->repository->forceDelete($declaration);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  massForceDelete
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Permanently delete multiple declarations (admin only).
     */
    public function massForceDeleteDeclarations(array $ids): int
    {
        $deletedCount = 0;

        foreach ($ids as $id) {
            $declaration = $this->repository->findTrashed($id);
            if ($declaration) {
                $this->repository->forceDelete($declaration);
                $deletedCount++;
            }
        }

        return $deletedCount;
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Analytics
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Get data for analytics page.
     *
     * @return array{years: Collection, statuses: Collection}
     */
    public function getAnalyticsData(): array
    {
        return [
            'years'    => $this->repository->getCountsByYear(),
            'statuses' => $this->repository->getCountsByStatus(),
        ];
    }
}
