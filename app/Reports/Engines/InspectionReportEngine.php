<?php

namespace App\Reports\Engines;

use App\Models\Inspection;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;

class InspectionReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'inspection';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = Inspection::query()
            ->with([
                'asset:id,serial_number,asset_tag,product_id',
                'asset.product:id,name',
                'inspector:id,name',
                'movement.document:id,number',
            ]);

        $this->applyDateRange($query, $filters, 'occurred_at');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'occurred_at', 'desc');

        $inspections = $query
            ->limit((int) ($filters['per_page'] ?? 200))
            ->get();

        $rows = $inspections->map(function (Inspection $inspection) {
            return [
                'inspected_at' => $this->formatDateTime($inspection->inspected_at),
                'rental_number' => $inspection->movement?->document?->number,
                'asset' => $inspection->asset_label,
                'status' => $inspection->status,
                'inspector' => $inspection->inspector_name,
                'notes' => $inspection->notes,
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
