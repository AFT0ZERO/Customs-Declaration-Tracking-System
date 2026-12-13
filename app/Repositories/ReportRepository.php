<?php

namespace App\Repositories;

use App\Models\CustomDeclaration;
use App\Models\DeclarationHistory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReportRepository
{
    /**
     * Declarations matching the attribute filters (status, center, year)
     * and, if given, a date range on created_at or updated_at.
     *
     * $scope: 'active' (default), 'with' (include archived) or 'only' (archived only).
     */
    public function declarations(array $filters, string $scope = 'active', bool $withDates = true): Builder
    {
        $query = match ($scope) {
            'with'  => CustomDeclaration::withTrashed(),
            'only'  => CustomDeclaration::onlyTrashed(),
            default => CustomDeclaration::query(),
        };

        if (! empty($filters['statuses'])) {
            $query->whereIn('status', $filters['statuses']);
        }
        if (! empty($filters['types'])) {
            $query->whereIn('declaration_type', $filters['types']);
        }
        if (! empty($filters['years'])) {
            $query->whereIn('year', $filters['years']);
        }

        if ($withDates) {
            $field = $filters['date_field'] ?? 'created_at';
            if (! empty($filters['date_from'])) {
                $query->whereDate($field, '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $query->whereDate($field, '<=', $filters['date_to']);
            }
        }

        return $query;
    }

    /**
     * Row counts grouped by one or more columns.
     */
    public function countsBy(Builder $query, array $columns): Collection
    {
        return (clone $query)
            ->select($columns)
            ->selectRaw('COUNT(*) as count')
            ->groupBy($columns)
            ->get()
            ->toBase();
    }

    /**
     * Timestamps of a column within [from, to].
     */
    public function timestampsBetween(Builder $query, string $column, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return (clone $query)
            ->whereBetween($column, [$from, $to])
            ->pluck($column)
            ->toBase();
    }

    /**
     * Timestamps of status changes within [from, to] for the given declarations.
     * A declaration's first history entry records its creation, not a change,
     * so it is left out.
     */
    public function statusChangeTimestamps(Builder $declarations, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return DeclarationHistory::query()
            ->whereIn('declaration_id', (clone $declarations)->select('id'))
            ->whereBetween('created_at', [$from, $to])
            ->whereRaw('id > (SELECT MIN(h2.id) FROM declaration_history h2 WHERE h2.declaration_id = declaration_history.declaration_id)')
            ->pluck('created_at')
            ->toBase();
    }

    /**
     * Every year that appears on a declaration, archived ones included.
     */
    public function allYears(): array
    {
        return CustomDeclaration::withTrashed()
            ->select('year')->distinct()->orderByDesc('year')
            ->pluck('year')->all();
    }
}
