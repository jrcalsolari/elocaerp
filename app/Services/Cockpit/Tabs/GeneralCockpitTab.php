<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitDrilldownService;
use App\Services\Cockpit\CockpitFinancialDimensionChartService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Services\Cockpit\CockpitSparklineService;
use App\Services\Financial\FinancialTitleSummaryService;
use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\Onboarding\CompanyModules;
use Illuminate\Support\Facades\DB;

class GeneralCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'geral';
    }

    public function label(): string
    {
        return 'Geral';
    }

    public function icon(): string
    {
        return 'gauge-high';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $sparklines = app(CockpitSparklineService::class);
        $summary = app(FinancialTitleSummaryService::class);

        $receivable = $summary->summarize(
            FinancialTitle::query()->where('type', FinancialTitleType::Receivable)
        );
        $payable = $summary->summarize(
            FinancialTitle::query()->where('type', FinancialTitleType::Payable)
        );
        $receivableUpcoming7d = $summary->upcomingWithinDays(
            FinancialTitle::query()->where('type', FinancialTitleType::Receivable),
            7,
        );
        $payableUpcoming7d = $summary->upcomingWithinDays(
            FinancialTitle::query()->where('type', FinancialTitleType::Payable),
            7,
        );

        $activeRentals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->count();
        $openShipments = Shipment::query()
            ->whereNotIn('status', ['cancelled', 'completed', 'delivered'])
            ->count();
        $partnersCount = Partner::query()->whereNull('merged_into_id')->count();
        $productsCount = Product::query()->catalogProducts()->count();

        $widgets = [
            $this->widget('receivable_overdue', 'Receber — vencidos', $receivable['overdue']['total'], 'money', 'red', 'receivable_overdue', $receivable['overdue']['count'], [
                'size' => 'hero',
                'icon' => 'triangle-exclamation',
                'sparkline' => $sparklines->overdueReceivableDailyTotals(),
            ]),
            $this->widget('receivable_today', 'Receber — hoje', $receivable['due_today']['total'], 'money', 'amber', 'receivable_due_today', $receivable['due_today']['count'], [
                'icon' => 'clock',
            ]),
            $this->widget('receivable_upcoming_7d', 'Receber — 7 dias', $receivableUpcoming7d['total'], 'money', 'sky', 'receivable_upcoming_7d', $receivableUpcoming7d['count'], [
                'icon' => 'calendar',
            ]),
            $this->widget('payable_overdue', 'Pagar — vencidos', $payable['overdue']['total'], 'money', 'red', 'payable_overdue', $payable['overdue']['count'], [
                'size' => 'hero',
                'icon' => 'triangle-exclamation',
            ]),
            $this->widget('payable_today', 'Pagar — hoje', $payable['due_today']['total'], 'money', 'amber', 'payable_due_today', $payable['due_today']['count'], [
                'icon' => 'clock',
            ]),
            $this->widget('payable_upcoming_7d', 'Pagar — 7 dias', $payableUpcoming7d['total'], 'money', 'sky', 'payable_upcoming_7d', $payableUpcoming7d['count'], [
                'icon' => 'calendar',
            ]),
            $this->widget('active_rentals', 'Locações ativas', $activeRentals, 'number', 'indigo', 'active_rentals', null, [
                'size' => 'sm',
                'icon' => 'calendar-days',
            ]),
            $this->widget('open_shipments', 'Envios abertos', $openShipments, 'number', 'sky', 'open_shipments', null, [
                'size' => 'sm',
                'icon' => 'truck',
            ]),
            $this->widget('partners_count', 'Parceiros', $partnersCount, 'number', 'gray', 'partners_count', null, [
                'size' => 'sm',
                'icon' => 'users',
            ]),
            $this->widget('products_count', 'Produtos', $productsCount, 'number', 'gray', 'products_count', null, [
                'size' => 'sm',
                'icon' => 'boxes-stacked',
            ]),
        ];

        return $this->payload($widgets, $this->buildCharts(
            $receivable['due_today']['total'],
            $payable['due_today']['total'],
        ));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(float $receivableToday, float $payableToday): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $months = $charts->monthLabels(6);
        $openStatuses = app(CockpitDrilldownService::class)->openFinancialStatusKeys();

        $receivable = [];
        $payable = [];

        foreach (collect(range(5, 0))->map(fn ($offset) => now()->subMonths($offset)) as $month) {
            $receivable[] = (float) FinancialTitle::query()
                ->where('type', FinancialTitleType::Receivable)
                ->whereIn('status', $openStatuses)
                ->whereYear('due_date', $month->year)
                ->whereMonth('due_date', $month->month)
                ->sum(DB::raw(FinancialTitle::outstandingBalanceSql()));

            $payable[] = (float) FinancialTitle::query()
                ->where('type', FinancialTitleType::Payable)
                ->whereIn('status', $openStatuses)
                ->whereYear('due_date', $month->year)
                ->whereMonth('due_date', $month->month)
                ->sum(DB::raw(FinancialTitle::outstandingBalanceSql()));
        }

        $days14 = $charts->dayLabels(14);
        $receivable14 = collect(range(13, 0))->map(fn ($offset) => (float) FinancialTitle::query()
            ->where('type', FinancialTitleType::Receivable)
            ->whereIn('status', $openStatuses)
            ->whereDate('due_date', now()->subDays($offset)->toDateString())
            ->sum(DB::raw(FinancialTitle::outstandingBalanceSql())))->all();
        $payable14 = collect(range(13, 0))->map(fn ($offset) => (float) FinancialTitle::query()
            ->where('type', FinancialTitleType::Payable)
            ->whereIn('status', $openStatuses)
            ->whereDate('due_date', now()->subDays($offset)->toDateString())
            ->sum(DB::raw(FinancialTitle::outstandingBalanceSql())))->all();

        $rentalsByMonth = $charts->countByMonth(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Rental)
                ->whereNotIn('status', ['cancelled']),
            'created_at',
        );

        $operationalMix = [
            CommercialDocument::query()->where('type', CommercialDocumentType::Rental)->where('status', 'active')->count(),
            Shipment::query()->whereNotIn('status', ['cancelled', 'completed'])->count(),
            ReturnEntry::query()->whereNotIn('status', ['cancelled', 'completed'])->count(),
            CommercialDocument::query()->where('type', CommercialDocumentType::Ticket)->whereIn('status', ['open', 'in_progress'])->count(),
        ];

        $salesMonthly = $charts->sumByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->whereNotIn('status', ['cancelled']),
            'total',
            'issue_date',
        );

        $osMonthly = $charts->countByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::ServiceOrder)->whereNotIn('status', ['cancelled']),
        );

        $tickets14 = $charts->countByDay(
            CommercialDocument::query()->where('type', CommercialDocumentType::Ticket)->whereNotIn('status', ['cancelled']),
        );

        $overdueReceivable = (float) FinancialTitle::query()
            ->where('type', FinancialTitleType::Receivable)
            ->whereIn('status', $openStatuses)
            ->whereDate('due_date', '<', now()->toDateString())
            ->sum(DB::raw(FinancialTitle::outstandingBalanceSql()));
        $overduePayable = (float) FinancialTitle::query()
            ->where('type', FinancialTitleType::Payable)
            ->whereIn('status', $openStatuses)
            ->whereDate('due_date', '<', now()->toDateString())
            ->sum(DB::raw(FinancialTitle::outstandingBalanceSql()));
        $overdueTotal = $overdueReceivable + $overduePayable;
        $overdueReceivablePct = $overdueTotal > 0 ? round(($overdueReceivable / $overdueTotal) * 100, 1) : 0;

        $documentMix = array_filter([
            ['name' => 'Vendas (mês)', 'module' => CompanyModuleCatalog::MODULE_SALES, 'y' => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->whereNotIn('status', ['cancelled'])->whereMonth('issue_date', now()->month)->whereYear('issue_date', now()->year)->count()],
            ['name' => 'Locações ativas', 'module' => CompanyModuleCatalog::MODULE_RENTALS, 'y' => $operationalMix[0]],
            ['name' => 'O.S. abertas', 'module' => CompanyModuleCatalog::MODULE_SERVICE_ORDERS, 'y' => CommercialDocument::query()->where('type', CommercialDocumentType::ServiceOrder)->whereNotIn('status', ['cancelled', 'completed'])->count()],
            ['name' => 'Chamados abertos', 'module' => CompanyModuleCatalog::MODULE_TICKETS, 'y' => $operationalMix[3]],
        ], fn (array $row) => CompanyModules::has($row['module']));
        $documentMix = array_map(fn (array $row) => ['name' => $row['name'], 'y' => $row['y']], $documentMix);

        $operationalCategories = [
            ['label' => 'Locações', 'module' => CompanyModuleCatalog::MODULE_RENTALS],
            ['label' => 'Envios', 'module' => CompanyModuleCatalog::MODULE_RENTALS],
            ['label' => 'Retornos', 'module' => CompanyModuleCatalog::MODULE_RENTALS],
            ['label' => 'Chamados', 'module' => CompanyModuleCatalog::MODULE_TICKETS],
        ];
        $visibleOperational = array_keys(array_filter(
            $operationalCategories,
            fn (array $category) => CompanyModules::has($category['module']),
        ));

        $result = [
            $charts->column('cashflow', 'Fluxo previsto (6 meses)', $months, [
                ['name' => 'A receber', 'data' => $receivable],
                ['name' => 'A pagar', 'data' => $payable],
            ], ['colSpan' => 2, 'height' => 320]),
            $charts->areaspline('cashflow_14d', 'Vencimentos — 14 dias', $days14, [
                ['name' => 'A receber', 'data' => $receivable14],
                ['name' => 'A pagar', 'data' => $payable14],
            ]),
            $charts->column('rentals_monthly', 'Locações criadas (6 meses)', $months, [
                ['name' => 'Locações', 'data' => $rentalsByMonth],
            ], ['valuePrefix' => '']),
        ];

        if ($visibleOperational !== []) {
            $result[] = $charts->column(
                'operational_mix',
                'Operação em andamento',
                array_map(fn (int $index) => $operationalCategories[$index]['label'], $visibleOperational),
                [['name' => 'Abertos', 'data' => array_map(fn (int $index) => $operationalMix[$index], $visibleOperational)]],
                ['valuePrefix' => ''],
            );
        }

        $result[] = $receivableToday > 0 || $payableToday > 0
            ? $charts->donut('today_pie', 'Hoje — receber vs pagar', [
                ['name' => 'A receber', 'y' => $receivableToday],
                ['name' => 'A pagar', 'y' => $payableToday],
            ])
            : $charts->donut('today_pie', 'Hoje — receber vs pagar', [], ['emptyMessage' => 'Sem títulos com vencimento hoje.']);

        $result[] = $charts->column('general_sales_6m', 'Faturamento vendas (6 meses)', $months, [[
            'name' => 'Vendas',
            'data' => $salesMonthly,
        ]]);
        $result[] = $charts->column('general_os_6m', 'Ordens de serviço (6 meses)', $months, [[
            'name' => 'O.S.',
            'data' => $osMonthly,
        ]], ['valuePrefix' => '']);
        $result[] = $charts->areaspline('general_tickets_14d', 'Chamados criados — 14 dias', $days14, [[
            'name' => 'Chamados',
            'data' => $tickets14,
        ]], ['valuePrefix' => '']);
        $result[] = $charts->gauge('general_overdue_receivable_pct', 'Vencidos — % a receber', $overdueReceivablePct, [
            'subtitle' => 'Participação do a receber no total vencido',
        ]);
        if ($documentMix !== []) {
            $result[] = $charts->donut('general_document_mix', 'Mix operacional', array_values(array_filter($documentMix, fn ($row) => $row['y'] > 0)));
        }

        $products = app(CockpitProductChartService::class);
        $dimensions = app(CockpitFinancialDimensionChartService::class);
        $result[] = $charts->productBar('general_top_products_sales', 'Top produtos vendidos (90 dias)', $products->topByDocumentTypes([CommercialDocumentType::Sale], 90));
        $result[] = $charts->productBar('general_top_products_rentals', 'Top produtos locados (90 dias)', $products->topByDocumentTypes([CommercialDocumentType::Rental], 90), 'quantity', [
            'seriesName' => 'Qtd. locada',
        ]);
        $result[] = $charts->dimensionBar('general_cost_center_open', 'Centros de custo — títulos em aberto', $dimensions->topCostCentersByTitles(null, true));
        $result[] = $charts->dimensionBar('general_chart_account_open', 'Plano de contas — títulos em aberto', $dimensions->topChartOfAccountsByTitles(null, true));

        return $result;
    }
}
