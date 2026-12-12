<?php

namespace App\Reports\Engines;

use App\Models\Shipment;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnComposer;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Tql\ShipmentTqlFields;

class OperationalShipmentReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'operational_shipment';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);
        if ($columns === []) {
            $columns = ReportColumnComposer::shipmentColumns();
        }

        $query = Shipment::query()
            ->with([
                'branch:id,name',
                'carrier',
                'warehouse:id,name',
                'document:id,number,type',
                'document.parties.partner:id,name',
                'items.product:id,name,sku',
            ]);

        $this->applyBranchFilter($query, $filters);
        $this->applyDateRange($query, $filters, 'occurred_at');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->tql->applySafely($query, $filters['tql'] ?? '', ShipmentTqlFields::definitions());

        $totalRows = (clone $query)->count();

        $this->applyReportQuerySort($query, $definition, $filters, 'occurred_at', 'desc');

        $shipments = $query
            ->limit((int) ($filters['per_page'] ?? 200))
            ->get();

        $rows = $shipments->map(function (Shipment $shipment) {
            $document = $shipment->document;
            $customer = $document?->parties->firstWhere('role', 'customer')?->partner?->name;
            $products = $shipment->items
                ->map(fn ($item) => $item->product?->name ?? $item->product?->sku)
                ->filter()
                ->unique()
                ->implode('; ');

            return [
                'branch' => $shipment->branch?->name,
                'number' => $shipment->uuid,
                'document' => $document?->number,
                'rental_number' => $document?->number,
                'customer' => $customer,
                'warehouse' => $shipment->warehouse?->name,
                'carrier' => $shipment->carrier?->name,
                'scheduled_date' => $this->formatDate($shipment->scheduled_date),
                'shipped_at' => $this->formatDateTime($shipment->occurred_at),
                'shipment_date' => $this->formatDateTime($shipment->occurred_at),
                'status' => $shipment->status,
                'products' => $products ?: null,
                'notes' => $shipment->notes,
                'created_at' => $shipment->created_at?->format('d/m/Y H:i'),
            ];
        })->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => $totalRows],
            $filters,
            ['totalRows' => $totalRows],
        );
    }
}
