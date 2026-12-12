<?php

namespace App\Reports\Engines;

use App\Models\ReturnEntry;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;

class OperationalReturnReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'operational_return';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = ReturnEntry::query()
            ->with([
                'branch:id,name',
                'document:id,number,type',
                'document.parties.partner:id,name',
                'items.product:id,name,sku',
            ]);

        $this->applyBranchFilter($query, $filters);
        $this->applyDateRange($query, $filters, 'occurred_at');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'occurred_at', 'desc');

        $returns = $query
            ->limit((int) ($filters['per_page'] ?? 200))
            ->get();

        $rows = $returns->map(function (ReturnEntry $return) {
            $document = $return->document;
            $customer = $document?->parties->firstWhere('role', 'customer')?->partner?->name;
            $products = $return->items
                ->map(fn ($item) => $item->product?->name ?? $item->product?->sku)
                ->filter()
                ->unique()
                ->implode('; ');

            return [
                'branch' => $return->branch?->name,
                'rental_number' => $document?->number,
                'customer' => $customer,
                'return_date' => $this->formatDateTime($return->occurred_at),
                'status' => $return->status,
                'products' => $products ?: null,
                'notes' => $return->notes,
            ];
        })->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => count($rows)],
            $filters,
        );
    }
}
