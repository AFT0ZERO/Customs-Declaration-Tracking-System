<?php

namespace App\Repositories;

use App\Models\CustomDeclaration;
use App\Models\DeclarationHistory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CustomDeclarationRepository
{
    // ──────────────────────────────────────────────────────────────────────────
    //  Active declarations
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Return a paginated list of active (non-deleted) declarations.
     *
     * @param  array|null  $search  Filtered declaration_number array (already normalised by caller).
     * @param  array  $filters  Associative array of active filters.
     * @param  string  $sort  Column to sort by (already validated by caller).
     * @param  string  $direction  'asc' | 'desc'
     */
    public function paginateActive(
        ?array $search,
        array $filters,
        string $sort,
        string $direction,
        int $perPage = 50
    ): LengthAwarePaginator {
        $query = CustomDeclaration::query();

        $this->applySearchAndFilters($query, $search, $filters);

        if ($sort === 'declaration_number') {
            $query->orderByRaw('CAST(declaration_number AS UNSIGNED) '.$direction);
        } else {
            $query->orderBy($sort, $direction);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Apply the declaration-number search and the advanced filters to a query.
     */
    private function applySearchAndFilters(Builder $query, ?array $search, array $filters): void
    {
        if (! empty($search)) {
            $query->whereIn('declaration_number', $search);
        }

        if (! empty($filters['statuses'])) {
            $query->whereIn('status', $filters['statuses']);
        }
        if (! empty($filters['types'])) {
            $query->whereIn('declaration_type', $filters['types']);
        }
        if (! empty($filters['years'])) {
            $query->whereIn('year', $filters['years']);
        }
        if (! empty($filters['created_from'])) {
            $query->whereDate('created_at', '>=', $filters['created_from']);
        }
        if (! empty($filters['created_to'])) {
            $query->whereDate('created_at', '<=', $filters['created_to']);
        }
        if (! empty($filters['updated_from'])) {
            $query->whereDate('updated_at', '>=', $filters['updated_from']);
        }
        if (! empty($filters['updated_to'])) {
            $query->whereDate('updated_at', '<=', $filters['updated_to']);
        }
        if (! empty($filters['today_only'])) {
            $startOfToday = now()->startOfDay();
            $query->where(function (Builder $q) use ($startOfToday) {
                $q->where('created_at', '>=', $startOfToday)
                  ->orWhere('updated_at', '>=', $startOfToday);
            });
        }
    }

    /**
     * Of the searched numbers, return those that match at least one record
     * (across all pages) with the given filters applied.
     *
     * @param  array<int, string>  $search
     * @return array<int, string>
     */
    public function matchedNumbers(array $search, array $filters, bool $trashed = false): array
    {
        $query = $trashed ? CustomDeclaration::onlyTrashed() : CustomDeclaration::query();
        $this->applySearchAndFilters($query, $search, $filters);

        return $query->distinct()->pluck('declaration_number')->map(fn ($n) => (string) $n)->all();
    }

    /**
     * Of the given numbers, return those that already exist (including
     * archived/soft-deleted rows) for the given type and year.
     *
     * @param  array<int, string>  $numbers
     * @return array<int, string>
     */
    public function existingNumbers(array $numbers, string $type, int $year): array
    {
        return CustomDeclaration::withTrashed()
            ->where('declaration_type', $type)
            ->where('year', $year)
            ->whereIn('declaration_number', $numbers)
            ->pluck('declaration_number')
            ->map(fn ($n) => (string) $n)
            ->all();
    }

    /**
     * Distinct years present in the declarations table (newest first).
     */
    public function distinctYears(bool $trashed = false): array
    {
        $query = $trashed ? CustomDeclaration::onlyTrashed() : CustomDeclaration::query();

        return $query->select('year')->distinct()->orderByDesc('year')->pluck('year')->all();
    }

    /**
     * Create a new declaration record.
     */
    public function create(array $data): CustomDeclaration
    {
        return CustomDeclaration::create($data);
    }

    /**
     * Find an active declaration or throw ModelNotFoundException.
     */
    public function findOrFail(int $id): CustomDeclaration
    {
        return CustomDeclaration::findOrFail($id);
    }

    /**
     * Persist changes to an existing declaration.
     */
    public function save(CustomDeclaration $declaration): void
    {
        $declaration->save();
    }

    /**
     * Soft-delete a declaration.
     */
    public function delete(CustomDeclaration $declaration): void
    {
        $declaration->delete();
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Trashed (soft-deleted) declarations
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Find a declaration including soft-deleted ones, or throw.
     */
    public function findWithTrashedOrFail(int $id): CustomDeclaration
    {
        return CustomDeclaration::withTrashed()->findOrFail($id);
    }

    /**
     * Find a soft-deleted declaration (returns null if not found).
     */
    public function findTrashed(int $id): ?CustomDeclaration
    {
        return CustomDeclaration::withTrashed()->find($id);
    }

    /**
     * Restore a soft-deleted declaration.
     */
    public function restore(CustomDeclaration $declaration): void
    {
        $declaration->restore();
    }

    /**
     * Permanently delete a declaration (force delete, bypassing soft delete).
     */
    public function forceDelete(CustomDeclaration $declaration): void
    {
        $declaration->forceDelete();
    }

    /**
     * Return paginated trashed declarations, optionally filtered by declaration_number.
     *
     * @param  array|null  $search  Already-normalised search array.
     * @param  array  $filters  Associative array of active filters.
     * @param  string  $sort  Column to sort by (already validated by caller).
     * @param  string  $direction  'asc' | 'desc'
     */
    public function paginateTrashed(
        ?array $search,
        array $filters,
        string $sort,
        string $direction,
        int $perPage = 50
    ): LengthAwarePaginator {
        $query = CustomDeclaration::onlyTrashed();

        $this->applySearchAndFilters($query, $search, $filters);

        if ($sort === 'declaration_number') {
            $query->orderByRaw('CAST(declaration_number AS UNSIGNED) '.$direction);
        } else {
            $query->orderBy($sort, $direction);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Return ordered history records for a given declaration.
     */
    public function getHistory(CustomDeclaration $declaration): Collection
    {
        return $declaration->histories()
            ->orderBy('created_at', 'desc')
            ->get();
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Declaration History
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Create a history entry for a declaration.
     */
    public function createHistory(array $data): DeclarationHistory
    {
        return DeclarationHistory::create($data);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Analytics
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Get declaration counts grouped by year.
     */
    public function getCountsByYear(): Collection
    {
        return CustomDeclaration::selectRaw('year, COUNT(*) as count')
            ->groupBy('year')
            ->orderBy('year', 'desc')
            ->get();
    }

    /**
     * Get declaration counts grouped by status.
     */
    public function getCountsByStatus(): Collection
    {
        return CustomDeclaration::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->get();
    }
}
