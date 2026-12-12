<?php

namespace App\Reports\Engines;

use App\Models\FieldExpense;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Tql\FieldExpenseTqlFields;

class FieldExpenseReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'field_expense';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);
        $detailed = (bool) ($filters['detailed'] ?? false);

        $query = FieldExpense::query()
            ->with([
                'visit:id,sequence,commercial_document_id',
                'visit.serviceOrder:id,number',
                'technician.partner:id,name',
                'allocations.serviceOrder:id,number',
            ]);

        $this->applyDateRange($query, $filters, 'created_at');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->tql->applySafely($query, $filters['tql'] ?? '', FieldExpenseTqlFields::definitions());

        $totalAmount = (float) (clone $query)->sum('amount');
        $totalCount = (clone $query)->count();

        $this->applyReportQuerySort($query, $definition, $filters, 'created_at', 'desc');

        $expenses = $query->limit((int) ($filters['per_page'] ?? 500))->get();

        $rows = [];
        foreach ($expenses as $expense) {
            $base = [
                'expense_date' => $this->formatDateTime($expense->created_at),
                'technician' => $expense->technician?->partner?->name,
                'visit_sequence' => $expense->visit?->sequence,
                'service_order' => $expense->visit?->serviceOrder?->number,
                'amount' => $this->formatMoney($expense->amount),
                'status' => $expense->status,
                'description' => $expense->description,
            ];

            if ($detailed && $expense->allocations->isNotEmpty()) {
                foreach ($expense->allocations as $allocation) {
                    $rows[] = array_merge($base, [
                        'allocated_service_order' => $allocation->serviceOrder?->number,
                        'allocated_amount' => $this->formatMoney($allocation->amount),
                        'share_percent' => $allocation->share_percent !== null
                            ? number_format((float) $allocation->share_percent, 2, ',', '.')
                            : null,
                    ]);
                }
            } else {
                $rows[] = array_merge($base, [
                    'allocated_service_order' => null,
                    'allocated_amount' => null,
                    'share_percent' => null,
                ]);
            }
        }

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => $detailed ? count($rows) : $totalCount,
                'total_amount' => $this->formatMoney($totalAmount),
            ],
            $filters,
            ['totalRows' => $totalCount],
        );
    }
}
