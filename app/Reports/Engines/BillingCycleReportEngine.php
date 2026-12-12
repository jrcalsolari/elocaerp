<?php

namespace App\Reports\Engines;

use App\Models\BillingCycle;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;

class BillingCycleReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'billing_cycle';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = BillingCycle::query()
            ->with([
                'document:id,number',
                'document.parties.partner:id,name',
            ]);

        $this->applyDateRange($query, $filters, 'due_date');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'due_date', 'desc');

        $cycles = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $cycles->map(function (BillingCycle $cycle) {
            return [
                'rental_number' => $cycle->document?->number,
                'cycle_number' => $cycle->cycle_number,
                'period_start' => $this->formatDate($cycle->period_start),
                'period_end' => $this->formatDate($cycle->period_end),
                'due_date' => $this->formatDate($cycle->due_date),
                'amount' => $this->formatMoney($cycle->amount),
                'status' => $cycle->status,
            ];
        })->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => count($rows),
                'total_amount' => $this->formatMoney($cycles->sum('amount')),
            ],
            $filters,
        );
    }
}
