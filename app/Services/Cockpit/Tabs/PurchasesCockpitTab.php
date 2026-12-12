<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitFinancialDimensionChartService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Support\Status\StatusDefinitionJoin;

class PurchasesCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'compras';
    }

    public function label(): string
    {
        return 'Compras';
    }

    public function icon(): string
    {
        return 'bag-shopping';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $quotes = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseQuote)
            ->whereIn('status', ['draft', 'pending'])
            ->count();

        $orders = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->whereIn('status', ['draft', 'pending'])
            ->count();

        $widgets = [
            $this->widget('purchase_quotes', 'Cotações abertas', $quotes, 'number', 'sky', 'purchase_quotes', null, [
                'size' => 'lg',
                'icon' => 'file-circle-question',
            ]),
            $this->widget('purchase_orders', 'Pedidos em aberto', $orders, 'number', 'indigo', 'purchase_orders', null, [
                'size' => 'hero',
                'icon' => 'bag-shopping',
            ]),
        ];

        return $this->payload($widgets, $this->buildCharts($quotes, $orders));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(int $quotes, int $orders): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $months = $charts->monthLabels(6);

        $statusCounts = StatusDefinitionJoin::countByLabel(
            CommercialDocument::query()
                ->whereIn('type', [CommercialDocumentType::PurchaseQuote, CommercialDocumentType::PurchaseOrder])
        );

        $quotesMonthly = $charts->countByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::PurchaseQuote)->whereNotIn('status', ['cancelled']),
        );
        $ordersMonthly = $charts->countByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::PurchaseOrder)->whereNotIn('status', ['cancelled']),
        );

        $valueMonthly = $charts->sumByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::PurchaseOrder)->whereNotIn('status', ['cancelled']),
            'total',
            'issue_date',
        );

        $topSuppliers = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->whereDate('issue_date', '>=', now()->subDays(90)->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->with(['parties' => fn ($q) => $q->where('role', 'supplier')->with('partner:id,name')])
            ->get()
            ->groupBy(fn ($order) => $order->parties->first()?->partner?->name ?? 'Sem fornecedor')
            ->map(fn ($orders, $name) => ['name' => $name, 'total' => round($orders->sum('total'), 2)])
            ->sortByDesc('total')
            ->take(8)
            ->values()
            ->all();

        $typeCounts = CommercialDocument::query()
            ->whereIn('type', [CommercialDocumentType::PurchaseQuote, CommercialDocumentType::PurchaseOrder])
            ->whereNotIn('status', ['cancelled'])
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $openQuoteValue = (float) CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseQuote)
            ->whereNotIn('status', ['cancelled', 'completed', 'converted'])
            ->sum('total');
        $openOrderValue = (float) CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->whereNotIn('status', ['cancelled', 'completed', 'received'])
            ->sum('total');

        $days14 = $charts->dayLabels(14);
        $ordersDaily = $charts->countByDay(
            CommercialDocument::query()->where('type', CommercialDocumentType::PurchaseOrder)->whereNotIn('status', ['cancelled']),
            14,
            'issue_date',
        );

        $quoteValueMonthly = $charts->sumByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::PurchaseQuote)->whereNotIn('status', ['cancelled']),
            'total',
            'issue_date',
        );

        return [
            $charts->column('purchases_quotes_orders', 'Cotações vs pedidos', ['Cotações', 'Pedidos'], [[
                'name' => 'Em aberto',
                'data' => [$quotes, $orders],
            ]], ['valuePrefix' => '']),
            $charts->column('purchases_monthly_6m', 'Compras mensais (6 meses)', $months, [
                ['name' => 'Cotações', 'data' => $quotesMonthly],
                ['name' => 'Pedidos', 'data' => $ordersMonthly],
            ], ['valuePrefix' => '']),
            $charts->areaspline('purchases_value_6m', 'Valor pedidos (6 meses)', $months, [[
                'name' => 'Valor',
                'data' => $valueMonthly,
            ]]),
            $charts->bar('purchases_top_suppliers', 'Top fornecedores (90 dias)', collect($topSuppliers)->pluck('name')->all(), [[
                'name' => 'Valor',
                'data' => collect($topSuppliers)->pluck('total')->map(fn ($v) => (float) $v)->all(),
            ]], ['emptyMessage' => 'Sem pedidos no período.']),
            $charts->donut('purchases_status_donut', 'Compras por status', $charts->pluckGroupedDonut($statusCounts)),
            $charts->donut('purchases_type_donut', 'Cotações vs pedidos (total)', $charts->pluckGroupedDonut($typeCounts, function ($type) {
                return match ($type) {
                    CommercialDocumentType::PurchaseQuote->value => 'Cotações',
                    CommercialDocumentType::PurchaseOrder->value => 'Pedidos',
                    default => ucfirst(str_replace('_', ' ', (string) $type)),
                };
            })),
            $charts->bar('purchases_open_value', 'Valor em aberto', ['Cotações', 'Pedidos'], [[
                'name' => 'Valor',
                'data' => [$openQuoteValue, $openOrderValue],
            ]]),
            $charts->areaspline('purchases_orders_14d', 'Pedidos — 14 dias', $days14, [[
                'name' => 'Pedidos',
                'data' => $ordersDaily,
            ]], ['valuePrefix' => '']),
            $charts->areaspline('purchases_quote_value_6m', 'Valor cotações (6 meses)', $months, [[
                'name' => 'Valor',
                'data' => $quoteValueMonthly,
            ]]),
            $charts->productBar('purchases_top_products', 'Top produtos comprados (90 dias)', app(CockpitProductChartService::class)->topByDocumentTypes([CommercialDocumentType::PurchaseOrder], 90)),
            $charts->productBar('purchases_top_quoted_products', 'Top produtos cotados (90 dias)', app(CockpitProductChartService::class)->topByDocumentTypes([CommercialDocumentType::PurchaseQuote], 90), 'quantity', [
                'seriesName' => 'Qtd. cotada',
            ]),
            $charts->dimensionBar('purchases_cost_center', 'Compras por centro de custo (90 dias)', app(CockpitFinancialDimensionChartService::class)->topCostCentersByDocuments([
                CommercialDocumentType::PurchaseOrder,
                CommercialDocumentType::PurchaseQuote,
            ], 90)),
            $charts->dimensionBar('purchases_chart_account', 'Plano de contas — títulos de compras (90 dias)', app(CockpitFinancialDimensionChartService::class)->topChartOfAccountsByLinkedTitles([CommercialDocumentType::PurchaseOrder], FinancialTitleType::Payable, 90)),
        ];
    }
}
