<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\Inspection;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Support\Status\StatusDefinitionJoin;

class OperationCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'operacao';
    }

    public function label(): string
    {
        return 'Operação';
    }

    public function icon(): string
    {
        return 'truck';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $openShipments = Shipment::query()
            ->whereNotIn('status', ['cancelled', 'completed', 'delivered'])
            ->count();

        $openReturns = ReturnEntry::query()
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->count();

        $pendingInspections = Inspection::query()
            ->where('status', 'pending')
            ->count();

        $widgets = [
            $this->widget('open_shipments', 'Envios abertos', $openShipments, 'number', 'sky', 'open_shipments', null, [
                'size' => 'lg',
                'icon' => 'truck',
            ]),
            $this->widget('open_returns', 'Retornos abertos', $openReturns, 'number', 'indigo', 'open_returns', null, [
                'size' => 'lg',
                'icon' => 'reply-all',
            ]),
            $this->widget('pending_inspections', 'Vistorias pendentes', $pendingInspections, 'number', 'amber', 'pending_inspections', null, [
                'size' => 'hero',
                'icon' => 'clipboard-check',
            ]),
        ];

        return $this->payload($widgets, $this->buildCharts($openShipments, $openReturns));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(int $openShipments, int $openReturns): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $days14 = $charts->dayLabels(14);
        $months = $charts->monthLabels(6);

        $inspectionStatus = StatusDefinitionJoin::countByLabel(
            Inspection::query(),
            EntityType::Inspection
        );

        $shipmentStatus = StatusDefinitionJoin::countByLabel(
            Shipment::query(),
            EntityType::Shipment
        );

        $returnStatus = StatusDefinitionJoin::countByLabel(
            ReturnEntry::query(),
            EntityType::StockReturn
        );

        $movements14 = collect(range(13, 0))->map(fn ($offset) => Shipment::query()
            ->whereDate('created_at', now()->subDays($offset)->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->count() + ReturnEntry::query()
            ->whereDate('created_at', now()->subDays($offset)->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->count())->all();

        $shipmentsMonthly = $charts->countByMonth(
            Shipment::query()->whereNotIn('status', ['cancelled']),
        );
        $returnsMonthly = $charts->countByMonth(
            ReturnEntry::query()->whereNotIn('status', ['cancelled']),
        );

        $completedShipments = Shipment::query()
            ->where('status', 'completed')
            ->count();
        $completedReturns = ReturnEntry::query()
            ->where('status', 'completed')
            ->count();

        $inspections14 = $charts->countByDay(
            Inspection::query()->whereNotIn('status', ['cancelled']),
        );

        $completedMonthly = $charts->countByMonth(
            Shipment::query()->where('status', 'completed'),
        );

        return [
            $charts->column('operation_shipments_returns', 'Envios vs retornos abertos', ['Envios', 'Retornos'], [[
                'name' => 'Abertos',
                'data' => [$openShipments, $openReturns],
            ]], ['valuePrefix' => '']),
            $charts->areaspline('operation_movements_14d', 'Movimentos — 14 dias', $days14, [[
                'name' => 'Movimentos',
                'data' => $movements14,
            ]], ['colSpan' => 2, 'valuePrefix' => '']),
            $charts->donut('operation_inspection_status', 'Vistorias por status', $charts->pluckGroupedDonut($inspectionStatus)),
            $charts->donut('operation_shipment_status', 'Envios por status', $charts->pluckGroupedDonut($shipmentStatus)),
            $charts->donut('operation_return_status', 'Retornos por status', $charts->pluckGroupedDonut($returnStatus)),
            $charts->column('operation_monthly_6m', 'Movimentos mensais (6 meses)', $months, [
                ['name' => 'Envios', 'data' => $shipmentsMonthly],
                ['name' => 'Retornos', 'data' => $returnsMonthly],
            ], ['valuePrefix' => '']),
            $charts->column('operation_completed_open', 'Concluídos vs abertos', ['Envios concl.', 'Retornos concl.', 'Envios ab.', 'Retornos ab.'], [[
                'name' => 'Movimentos',
                'data' => [$completedShipments, $completedReturns, $openShipments, $openReturns],
            ]], ['valuePrefix' => '']),
            $charts->areaspline('operation_inspections_14d', 'Vistorias — 14 dias', $days14, [[
                'name' => 'Vistorias',
                'data' => $inspections14,
            ]], ['valuePrefix' => '']),
            $charts->column('operation_completed_6m', 'Concluídos mensais (6 meses)', $months, [[
                'name' => 'Concluídos',
                'data' => $completedMonthly,
            ]], ['valuePrefix' => '']),
            $charts->productBar('operation_top_shipped_products', 'Top produtos enviados (90 dias)', app(CockpitProductChartService::class)->topByOperationalMovements(CommercialDocumentType::Shipment->value, 90), 'quantity', [
                'seriesName' => 'Qtd. enviada',
            ]),
            $charts->productBar('operation_top_returned_products', 'Top produtos retornados (90 dias)', app(CockpitProductChartService::class)->topByOperationalMovements(CommercialDocumentType::RentalReturn->value, 90), 'quantity', [
                'seriesName' => 'Qtd. retornada',
            ]),
        ];
    }
}
