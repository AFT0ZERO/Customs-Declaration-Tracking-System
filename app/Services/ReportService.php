<?php

namespace App\Services;

use App\Repositories\ReportRepository;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReportService
{
    /** Most rows a declarations-list report shows. */
    public const LIST_LIMIT = 5000;

    public const TYPES = [
        'list'     => 'قائمة البيانات الجمركية',
        'summary'  => 'ملخص حسب الحالة والمركز',
        'activity' => 'تقرير النشاط',
    ];

    public function __construct(
        private readonly ReportRepository $repository
    ) {}

    public function availableYears(): array
    {
        return $this->repository->allYears();
    }

    /**
     * Build the report described by the validated request input.
     */
    public function generate(array $input): array
    {
        return match ($input['type']) {
            'list'     => $this->declarationsList($input),
            'summary'  => $this->summary($input),
            'activity' => $this->activity($input),
        };
    }

    private function scope(array $input): string
    {
        return ! empty($input['include_archived']) ? 'with' : 'active';
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Declarations list
    // ──────────────────────────────────────────────────────────────────────────

    private function declarationsList(array $input): array
    {
        $query = $this->repository->declarations($input, $this->scope($input));
        $field = $input['date_field'] ?? 'created_at';

        $total = (clone $query)->count();
        $rows  = $query->orderByDesc($field)->orderByDesc('id')->limit(self::LIST_LIMIT)->get();

        return [
            'rows'      => $rows,
            'total'     => $total,
            'truncated' => $total > self::LIST_LIMIT,
        ];
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Summary by status / center
    // ──────────────────────────────────────────────────────────────────────────

    private function summary(array $input): array
    {
        $query = $this->repository->declarations($input, $this->scope($input));

        $cells = $this->repository->countsBy($query, ['status', 'declaration_type']);

        $byStatus = $cells->groupBy('status')->map(fn (Collection $g) => (int) $g->sum('count'))->sortDesc();
        $byType   = $cells->groupBy('declaration_type')->map(fn (Collection $g) => (int) $g->sum('count'))->sortDesc();

        $matrix = [];
        foreach ($cells as $cell) {
            $matrix[$cell->status][$cell->declaration_type] = (int) $cell->count;
        }

        return [
            'byStatus' => $byStatus,
            'byType'   => $byType,
            'matrix'   => $matrix,
            'total'    => (int) $cells->sum('count'),
        ];
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  Daily / monthly activity
    // ──────────────────────────────────────────────────────────────────────────

    private function activity(array $input): array
    {
        $groupBy = $input['group_by'] ?? 'day';
        $from    = Carbon::parse($input['date_from'])->startOfDay();
        $to      = Carbon::parse($input['date_to'])->endOfDay();
        $format  = $groupBy === 'month' ? 'Y-m' : 'Y-m-d';

        // Added and changed declarations count even if they were archived later
        $all      = $this->repository->declarations($input, 'with', withDates: false);
        $archived = $this->repository->declarations($input, 'only', withDates: false);

        $series = [
            'added'    => $this->repository->timestampsBetween($all, 'created_at', $from, $to),
            'changed'  => $this->repository->statusChangeTimestamps($all, $from, $to),
            'archived' => $this->repository->timestampsBetween($archived, 'deleted_at', $from, $to),
        ];

        // One row per period in the range, including empty ones
        $rows   = [];
        $cursor = $groupBy === 'month' ? $from->copy()->startOfMonth() : $from->copy();
        while ($cursor <= $to) {
            $rows[$cursor->format($format)] = ['added' => 0, 'changed' => 0, 'archived' => 0];
            $groupBy === 'month' ? $cursor->addMonthNoOverflow() : $cursor->addDay();
        }

        foreach ($series as $name => $timestamps) {
            foreach ($timestamps as $timestamp) {
                $key = Carbon::parse($timestamp)->format($format);
                if (isset($rows[$key])) {
                    $rows[$key][$name]++;
                }
            }
        }

        return [
            'rows'    => $rows,
            'groupBy' => $groupBy,
            'totals'  => [
                'added'    => array_sum(array_column($rows, 'added')),
                'changed'  => array_sum(array_column($rows, 'changed')),
                'archived' => array_sum(array_column($rows, 'archived')),
            ],
        ];
    }
}
