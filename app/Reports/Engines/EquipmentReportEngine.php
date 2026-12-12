<?php

namespace App\Reports\Engines;

use App\Enums\CommercialDocumentType;
use App\Enums\ServiceOrderMaintenanceType;
use App\Models\CommercialDocument;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class EquipmentReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'equipment';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CommercialDocument::query()
            ->with(['branch:id,name', 'parties.partner:id,name'])
            ->where('type', CommercialDocumentType::ServiceOrder);

        $this->applyBranchFilter($query, $filters);
        $this->applyDateRange($query, $filters, 'issue_date');

        if (filled($filters['partner_id'] ?? null)) {
            $query->whereHas('parties', fn (Builder $q) => $q
                ->where('role', 'customer')
                ->where('partner_id', $filters['partner_id']));
        }

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        if (filled($filters['maintenance_type'] ?? null)) {
            $query->where('metadata->maintenance_type', $filters['maintenance_type']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'issue_date', 'desc');

        $documents = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = [];
        foreach ($documents as $document) {
            $customer = $document->parties->firstWhere('role', 'customer')?->partner?->name;
            $equipments = collect($document->metadata['equipments'] ?? []);
            $maintenanceType = ServiceOrderMaintenanceType::labelFor($document->metadata['maintenance_type'] ?? null);

            if ($equipments->isEmpty()) {
                $rows[] = [
                    'branch' => $document->branch?->name,
                    'document_number' => $document->number,
                    'customer' => $customer,
                    'equipment' => null,
                    'brand' => null,
                    'model' => null,
                    'serial' => null,
                    'maintenance_type' => $maintenanceType,
                    'issue_date' => $this->formatDate($document->issue_date),
                    'status' => $document->status,
                ];

                continue;
            }

            foreach ($equipments as $equipment) {
                if (filled($filters['equipment'] ?? null) && ! str_contains(strtolower((string) ($equipment['name'] ?? '')), strtolower($filters['equipment']))) {
                    continue;
                }
                if (filled($filters['brand'] ?? null) && ! str_contains(strtolower((string) ($equipment['brand'] ?? '')), strtolower($filters['brand']))) {
                    continue;
                }
                if (filled($filters['model'] ?? null) && ! str_contains(strtolower((string) ($equipment['model'] ?? '')), strtolower($filters['model']))) {
                    continue;
                }
                if (filled($filters['serial'] ?? null) && ! str_contains(strtolower((string) ($equipment['serial'] ?? '')), strtolower($filters['serial']))) {
                    continue;
                }

                $rows[] = [
                    'branch' => $document->branch?->name,
                    'document_number' => $document->number,
                    'customer' => $customer,
                    'equipment' => $equipment['name'] ?? null,
                    'brand' => $equipment['brand'] ?? null,
                    'model' => $equipment['model'] ?? null,
                    'serial' => $equipment['serial'] ?? null,
                    'maintenance_type' => $maintenanceType,
                    'issue_date' => $this->formatDate($document->issue_date),
                    'status' => $document->status,
                ];
            }
        }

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
