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
use App\Services\Cockpit\CockpitSparklineService;
use App\Support\Status\StatusDefinitionJoin;

class SalesCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'vendas';
    }

    public function label(): string
    {
        return 'Vendas';
    }

    public function icon(): string
    {
        return 'cart-shopping';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $sparklines = app(CockpitSparklineService::class);
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();

        $salesToday = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereDate('issue_date', $today)
            ->whereNotIn('status', ['cancelled'])
            ->count();
        $salesTodayTotal = (float) CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereDate('issue_date', $today)
            ->whereNotIn('status', ['cancelled'])
            ->sum('total');

        $salesMonth = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereDate('issue_date', '>=', $monthStart)
            ->whereNotIn('status', ['cancelled'])
            ->count();
        $salesMonthTotal = (float) CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereDate('issue_date', '>=', $monthStart)
            ->whereNotIn('status', ['cancelled'])
            ->sum('total');

        $pendingApproval = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->where('status', 'pending')
            ->count();

        $returns = CommercialDocument::query()
            ->where('type', CommercialDocumentType::SaleReturn)
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->count();

        $widgets = [
            $this->widget('sales_today', 'Vendas hoje', $salesTodayTotal, 'money', 'green', 'sales_today', $salesToday, [
                'size' => 'hero',
                'icon' => 'cart-shopping',
                'sparkline' => $sparklines->salesDailyTotals(),
            ]),
            $this->widget('sales_month', 'Vendas no mês', $salesMonthTotal, 'money', 'indigo', 'sales_month', $salesMonth, [
                'size' => 'lg',
                'icon' => 'chart-line',
            ]),
            $this->widget('sales_pending', 'Pendentes aprovação', $pendingApproval, 'number', 'amber', 'sales_pending', null, [
                'size' => 'md',
                'icon' => 'hourglass-half',
            ]),
            $this->widget('sale_returns', 'Devoluções em aberto', $returns, 'number', 'red', 'sale_returns', null, [
                'size' => 'md',
                'icon' => 'rotate-left',
            ]),
        ];

        return $this->payload($widgets, $this->buildCharts());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $days = $charts->dayLabels(30);
        $months = $charts->monthLabels(6);

        $dailyTotals = collect(range(29, 0))->map(fn ($offset) => (float) CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereDate('issue_date', now()->subDays($offset)->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->sum('total'))->all();

        $dailyCounts = collect(range(29, 0))->map(fn ($offset) => CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereDate('issue_date', now()->subDays($offset)->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->count())->all();

        $monthlyTotals = $charts->sumByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->whereNotIn('status', ['cancelled']),
            'total',
            'issue_date',
        );

        $topClients = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereDate('issue_date', '>=', now()->subDays(30)->toDateString())
            ->whereNotIn('status', ['cancelled'])
            ->with(['parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name')])
            ->get()
            ->groupBy(fn ($sale) => $sale->parties->first()?->partner?->name ?? 'Sem cliente')
            ->map(fn ($sales, $name) => ['name' => $name, 'total' => round($sales->sum('total'), 2)])
            ->sortByDesc('total')
            ->take(8)
            ->values()
            ->all();

        $statusCounts = StatusDefinitionJoin::countByLabel(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Sale)
                ->whereNotIn('status', ['cancelled']),
            EntityType::Sale
        );

        $returnsMonthly = $charts->countByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::SaleReturn)->whereNotIn('status', ['cancelled']),
            'created_at',
        );

        $salesCountMonthly = $charts->countByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->whereNotIn('status', ['cancelled']),
            'issue_date',
        );

        $days14 = $charts->dayLabels(14);
        $returns14 = $charts->countByDay(
            CommercialDocument::query()->where('type', CommercialDocumentType::SaleReturn)->whereNotIn('status', ['cancelled']),
        );

        $returnStatusCounts = StatusDefinitionJoin::countByLabel(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::SaleReturn)
                ->whereNotIn('status', ['cancelled']),
            EntityType::Sale
        );

        $products = app(CockpitProductChartService::class);
        $dimensions = app(CockpitFinancialDimensionChartService::class);
        $topProducts = $products->topByDocumentTypes([CommercialDocumentType::Sale], 30);
        $topProductsQty = $products->topByDocumentTypesQuantity([CommercialDocumentType::Sale], 30);
        $topCategories = $products->topCategoriesByDocumentTypes([CommercialDocumentType::Sale], 90);

        return [
            $charts->areaspline('sales_area_30d', 'Faturamento — 30 dias', $days, [
                ['name' => 'Vendas', 'data' => $dailyTotals],
            ], ['colSpan' => 2, 'height' => 320]),
            $charts->column('sales_count_30d', 'Quantidade vendida — 30 dias', $days, [
                ['name' => 'Vendas', 'data' => $dailyCounts],
            ], ['valuePrefix' => '']),
            $charts->bar('sales_top_clients', 'Top clientes (30 dias)', collect($topClients)->pluck('name')->all(), [
                ['name' => 'Faturamento', 'data' => collect($topClients)->pluck('total')->map(fn ($v) => (float) $v)->all()],
            ], ['emptyMessage' => 'Sem vendas nos últimos 30 dias.']),
            $charts->column('sales_monthly_6m', 'Faturamento mensal (6 meses)', $months, [
                ['name' => 'Faturamento', 'data' => $monthlyTotals],
            ]),
            $charts->donut('sales_status_donut', 'Vendas por status', $charts->pluckGroupedDonut($statusCounts)),
            $charts->column('sales_vs_returns_6m', 'Vendas vs devoluções (6 meses)', $months, [
                ['name' => 'Vendas', 'data' => $salesCountMonthly],
                ['name' => 'Devoluções', 'data' => $returnsMonthly],
            ], ['valuePrefix' => '']),
            $charts->areaspline('sales_returns_14d', 'Devoluções — 14 dias', $days14, [[
                'name' => 'Devoluções',
                'data' => $returns14,
            ]], ['valuePrefix' => '']),
            $charts->donut('sales_return_status_donut', 'Devoluções por status', $charts->pluckGroupedDonut($returnStatusCounts)),
            $charts->productBar('sales_top_products_value', 'Top produtos — faturamento (30 dias)', $topProducts),
            $charts->productBar('sales_top_products_qty', 'Top produtos — quantidade (30 dias)', $topProductsQty, 'quantity'),
            $charts->donut('sales_top_categories', 'Vendas por categoria (90 dias)', $topCategories, [
                'emptyMessage' => 'Sem vendas por categoria no período.',
            ]),
            $charts->dimensionBar('sales_cost_center', 'Vendas por centro de custo (90 dias)', $dimensions->topCostCentersByDocuments([CommercialDocumentType::Sale], 90)),
            $charts->dimensionBar('sales_chart_account', 'Plano de contas — títulos de vendas (90 dias)', $dimensions->topChartOfAccountsByLinkedTitles([CommercialDocumentType::Sale], FinancialTitleType::Receivable, 90)),
        ];
    }
}
