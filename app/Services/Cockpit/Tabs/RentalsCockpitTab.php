<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitFinancialDimensionChartService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Support\Status\StatusDefinitionJoin;
use Carbon\Carbon;

class RentalsCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'locacoes';
    }

    public function label(): string
    {
        return 'Locações';
    }

    public function icon(): string
    {
        return 'calendar-days';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $active = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->count();

        $expiringSoon = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->count();

        $overdue = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', now()->toDateString())
            ->count();

        $partialShipment = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'partially_shipped')
            ->count();

        $partialReturn = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'partially_returned')
            ->count();

        $widgets = [
            $this->widget('rentals_active', 'Ativas', $active, 'number', 'green', 'active_rentals', null, [
                'size' => 'hero',
                'icon' => 'key',
            ]),
            $this->widget('rentals_overdue', 'Fim vencido', $overdue, 'number', 'red', 'rentals_overdue', null, [
                'size' => 'lg',
                'icon' => 'triangle-exclamation',
            ]),
            $this->widget('rentals_expiring', 'Vencendo (7 dias)', $expiringSoon, 'number', 'amber', 'rentals_expiring', null, [
                'size' => 'lg',
                'icon' => 'bell',
            ]),
            $this->widget('rentals_partial_shipment', 'Parcialmente enviadas', $partialShipment, 'number', 'sky', 'rentals_partial_shipment', null, [
                'size' => 'md',
                'icon' => 'dolly',
            ]),
            $this->widget('rentals_partial_return', 'Parcialmente retornadas', $partialReturn, 'number', 'indigo', 'rentals_partial_return', null, [
                'size' => 'md',
                'icon' => 'reply',
            ]),
        ];

        return $this->payload($widgets, $this->buildCharts($active, $expiringSoon, $partialShipment, $partialReturn));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(int $active, int $expiringSoon, int $partialShipment, int $partialReturn): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $months = $charts->monthLabels(6);

        $days = collect(range(0, 6))->map(fn ($offset) => Carbon::today()->addDays($offset));
        $categories = $days->map(fn ($date) => $date->format('d/m'))->all();
        $expiringByDay = $days->map(fn ($date) => CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->whereDate('end_date', $date->toDateString())
            ->count())->all();

        $statusCounts = StatusDefinitionJoin::countByLabel(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Rental)
                ->whereNotIn('status', ['cancelled']),
            EntityType::Rental
        );

        $activeByMonth = $charts->countByMonth(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Rental)
                ->where('status', 'active'),
            'start_date',
        );

        $createdByMonth = $charts->countByMonth(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Rental)
                ->whereNotIn('status', ['cancelled']),
        );

        $valueByMonth = $charts->sumByMonth(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Rental)
                ->where('status', 'active'),
            'total',
            'start_date',
        );

        $expiringValueByDay = $days->map(fn ($date) => (float) CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->whereDate('end_date', $date->toDateString())
            ->sum('total'))->all();

        $completedMonthly = $charts->countByMonth(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Rental)
                ->whereIn('status', ['completed', 'closed', 'returned']),
        );

        $days14 = $charts->dayLabels(14);
        $newRentals14 = $charts->countByDay(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Rental)
                ->whereNotIn('status', ['cancelled']),
        );

        return [
            $charts->column('rentals_active_vs_expiring', 'Ativas vs vencendo', ['Ativas', 'Vencendo (7 dias)'], [[
                'name' => 'Locações',
                'data' => [$active, $expiringSoon],
            ]], ['valuePrefix' => '']),
            $charts->column('rentals_expiring_timeline', 'Vencimentos — próximos 7 dias', $categories, [[
                'name' => 'Vencimentos',
                'data' => $expiringByDay,
            ]], ['valuePrefix' => '']),
            $charts->donut('rentals_status_donut', 'Locações por status', $charts->pluckGroupedDonut($statusCounts)),
            $charts->column('rentals_created_6m', 'Novas locações (6 meses)', $months, [
                ['name' => 'Criadas', 'data' => $createdByMonth],
                ['name' => 'Ativas (início)', 'data' => $activeByMonth],
            ], ['valuePrefix' => '']),
            $charts->column('rentals_partial_ops', 'Operação parcial', ['Envio parcial', 'Retorno parcial'], [[
                'name' => 'Locações',
                'data' => [$partialShipment, $partialReturn],
            ]], ['valuePrefix' => '']),
            $charts->areaspline('rentals_value_6m', 'Valor locações ativas (6 meses)', $months, [[
                'name' => 'Valor',
                'data' => $valueByMonth,
            ]]),
            $charts->column('rentals_expiring_value_7d', 'Valor vencendo — 7 dias', $categories, [[
                'name' => 'Valor',
                'data' => $expiringValueByDay,
            ]]),
            $charts->column('rentals_completed_6m', 'Encerradas (6 meses)', $months, [[
                'name' => 'Locações',
                'data' => $completedMonthly,
            ]], ['valuePrefix' => '']),
            $charts->areaspline('rentals_new_14d', 'Novas locações — 14 dias', $days14, [[
                'name' => 'Locações',
                'data' => $newRentals14,
            ]], ['valuePrefix' => '']),
            $charts->productBar('rentals_top_products', 'Top produtos locados (90 dias)', app(CockpitProductChartService::class)->topByDocumentTypes([CommercialDocumentType::Rental], 90), 'quantity', [
                'seriesName' => 'Qtd. locada',
            ]),
            $charts->donut('rentals_top_categories', 'Locações por categoria (90 dias)', app(CockpitProductChartService::class)->topCategoriesByDocumentTypes([CommercialDocumentType::Rental], 90), [
                'emptyMessage' => 'Sem locações por categoria no período.',
            ]),
            $charts->dimensionBar('rentals_cost_center', 'Locações por centro de custo (90 dias)', app(CockpitFinancialDimensionChartService::class)->topCostCentersByDocuments([CommercialDocumentType::Rental], 90)),
            $charts->dimensionBar('rentals_chart_account', 'Plano de contas — títulos de locação (90 dias)', app(CockpitFinancialDimensionChartService::class)->topChartOfAccountsByLinkedTitles([CommercialDocumentType::Rental], FinancialTitleType::Receivable, 90)),
        ];
    }
}
