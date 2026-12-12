<?php

namespace App\Reports\Engines;

use App\Models\FieldVisit;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Services\Field\FieldVisitTraveledKmService;

class FieldKmRodadoReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly FieldVisitTraveledKmService $km) {}

    public function supports(string $engine): bool
    {
        return $engine === 'field_visit_km';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = FieldVisit::query()
            ->with([
                'serviceOrder:id,number',
                'serviceOrder.parties' => fn ($q) => $q->where('role', 'customer')->with('partner:id,name'),
                'responsibleTechnician.partner:id,name',
            ])
            ->whereNull('archived_at');

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('scheduled_at', '>=', $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('scheduled_at', '<=', $filters['date_to']);
        }

        $technicianIds = $filters['technician_id'] ?? [];
        if (! is_array($technicianIds)) {
            $technicianIds = [$technicianIds];
        }
        $technicianIds = array_filter($technicianIds);
        if ($technicianIds !== []) {
            $query->whereIn('responsible_technician_id', $technicianIds);
        }

        $totalCount = (clone $query)->count();
        $this->applyReportQuerySort($query, $definition, $filters, 'scheduled_at', 'desc');

        $visits = $query->limit((int) ($filters['per_page'] ?? 500))->get();

        $rows = $visits->map(function (FieldVisit $visit) {
            $km = $visit->traveled_km !== null
                ? (float) $visit->traveled_km
                : $this->km->estimateForVisit($visit);

            return [
                'technician' => $visit->responsibleTechnician?->partner?->name,
                'customer' => $visit->serviceOrder?->parties->first()?->partner?->name,
                'service_order' => $visit->serviceOrder?->number,
                'sequence' => $visit->sequence,
                'scheduled_at' => $this->formatDateTime($visit->scheduled_at),
                'status' => $visit->status,
                'traveled_km' => $km !== null ? number_format($km, 2, ',', '.') : null,
            ];
        })->all();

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
