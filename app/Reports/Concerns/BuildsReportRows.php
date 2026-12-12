<?php

namespace App\Reports\Concerns;

use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportSort;
use App\Reports\Support\ReportSortMaps;
use App\Support\Organization\LocationAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BuildsReportRows
{
    /**
     * @param  array<int, array{key: string, label: string, default?: bool}>  $catalog
     * @param  array<int, string>  $visibleColumnKeys
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $totals
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $meta
     */
    protected function buildReportResult(
        ReportDefinition $definition,
        array $catalog,
        array $visibleColumnKeys,
        array $rows,
        array $totals = [],
        array $filters = [],
        array $meta = [],
    ): ReportResult {
        $catalog = ReportSort::markSortableColumns($catalog);
        $resolvedColumns = $this->resolveColumns($catalog, $visibleColumnKeys);

        return new ReportResult(
            reportId: $definition->id,
            label: $definition->label,
            columns: $resolvedColumns,
            rows: $this->projectRows($catalog, $rows),
            totals: $totals,
            filters: $filters,
            meta: $meta,
            columnCatalog: $catalog,
        );
    }

    /**
     * @param  array<int, array{key: string, label: string, default?: bool}>  $columns
     * @param  array<int, string>  $visible
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    /**
     * @param  array<int, array{key: string, label: string, default?: bool}>  $catalog
     * @return list<string>
     */
    protected function catalogColumnKeys(array $catalog): array
    {
        return array_column($catalog, 'key');
    }

    protected function resolveColumns(array $columns, array $visible): array
    {
        if ($visible === []) {
            $defaults = array_values(array_filter($columns, fn (array $col) => ($col['default'] ?? false) === true));
            if ($defaults !== []) {
                return $defaults;
            }

            return array_slice($columns, 0, min(8, count($columns)));
        }

        $indexed = collect($columns)->keyBy('key');

        return collect($visible)
            ->map(fn (string $key) => $indexed->get($key))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{key: string, label: string}>  $columns
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function projectRows(array $columns, array $rows): array
    {
        $keys = array_column($columns, 'key');

        return array_map(function (array $row) use ($keys) {
            $projected = [];
            foreach ($keys as $key) {
                $projected[$key] = $row[$key] ?? null;
            }

            return $projected;
        }, $rows);
    }

    protected function formatMoney(mixed $value): string
    {
        return number_format((float) $value, 2, ',', '.');
    }

    protected function formatDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('d/m/Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    protected function formatDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('d/m/Y H:i');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<string, mixed>  $filters
     */
    protected function applyBranchFilter($query, array $filters, string $column = 'branch_id'): void
    {
        $branchIds = $filters['branch_ids'] ?? [];

        if ($branchIds !== []) {
            $query->whereIn($column, $branchIds);
        } elseif (filled($filters['branch_id'] ?? null)) {
            $query->where($column, $filters['branch_id']);
        }

        LocationAccess::resolveForAuthenticatedUser()->constrainBranchColumn($query, $column);
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<string, mixed>  $filters
     */
    protected function applyDateRange($query, array $filters, string $column = 'created_at'): void
    {
        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate($column, '>=', $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate($column, '<=', $filters['date_to']);
        }
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<string, mixed>  $filters
     */
    protected function applyReportQuerySort(
        Builder $query,
        ReportDefinition $definition,
        array $filters,
        ?string $defaultColumn = null,
        string $defaultDirection = 'desc',
    ): void {
        ReportSort::applyQueryOrder(
            $query,
            $definition,
            $filters,
            ReportSortMaps::for($definition),
            $defaultColumn,
            $defaultDirection,
        );
    }
}
