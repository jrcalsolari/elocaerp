<?php

namespace App\Reports\Engines;

use App\Models\FieldPending;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Tql\FieldPendingTqlFields;

class FieldPendingReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'field_pending';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = FieldPending::query()
            ->with([
                'serviceOrder:id,number',
                'visit:id,sequence',
                'asset.product:id,name',
            ]);

        $this->applyDateRange($query, $filters, 'created_at');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->tql->applySafely($query, $filters['tql'] ?? '', FieldPendingTqlFields::definitions());

        $totalCount = (clone $query)->count();
        $this->applyReportQuerySort($query, $definition, $filters, 'created_at', 'desc');

        $items = $query->limit((int) ($filters['per_page'] ?? 500))->get();

        $rows = $items->map(fn (FieldPending $pending) => [
            'service_order' => $pending->serviceOrder?->number,
            'visit_sequence' => $pending->visit?->sequence,
            'title' => $pending->title,
            'status' => $pending->status,
            'due_at' => $this->formatDateTime($pending->due_at),
            'resolved_at' => $this->formatDateTime($pending->resolved_at),
            'visible_to_customer' => $pending->visible_to_customer ? 'Sim' : 'Não',
            'asset' => $pending->asset?->product?->name,
        ])->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => $totalCount],
            $filters,
            ['totalRows' => $totalCount],
        );
    }
}
