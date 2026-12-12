<?php

namespace App\Services\Cockpit;

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\TicketDetail;
use App\Services\Financial\FinancialTitleStatusService;
use App\Services\Financial\FinancialTitleSummaryService;
use App\Services\Operation\TicketDashboard;
use App\Services\Organization\CompanyOnboardingService;
use App\Support\Onboarding\CompanyModuleCatalog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CockpitOverviewService
{
    /** @var list<string> */
    private const OPEN_COMMERCIAL = ['draft', 'open', 'pending', 'sent', 'negotiating'];

    /** @var list<string> */
    private const OPEN_SERVICE_ORDERS = ['open', 'in_progress', 'waiting_parts'];

    /**
     * Chave de KPI / card / alerta → módulos da empresa que o justificam (basta um).
     * Empresa que não loca não vê contratos, frota nem equipamentos; quem não tem chamados não vê SLA etc.
     *
     * @var array<string, list<string>>
     */
    private const SECTION_MODULES = [
        'revenue' => [CompanyModuleCatalog::MODULE_FINANCIAL, CompanyModuleCatalog::MODULE_SALES, CompanyModuleCatalog::MODULE_RENTALS],
        'contracts' => [CompanyModuleCatalog::MODULE_RENTALS],
        'assets' => [CompanyModuleCatalog::MODULE_RENTALS, CompanyModuleCatalog::MODULE_SERVICE_ORDERS, CompanyModuleCatalog::MODULE_FIELD],
        'orders' => [CompanyModuleCatalog::MODULE_SERVICE_ORDERS],
        'locacoes' => [CompanyModuleCatalog::MODULE_RENTALS],
        'financeiro' => [CompanyModuleCatalog::MODULE_FINANCIAL],
        'equipamentos' => [CompanyModuleCatalog::MODULE_RENTALS, CompanyModuleCatalog::MODULE_SERVICE_ORDERS, CompanyModuleCatalog::MODULE_FIELD],
        'manutencao' => [CompanyModuleCatalog::MODULE_SERVICE_ORDERS],
        'comercial' => [CompanyModuleCatalog::MODULE_SALES, CompanyModuleCatalog::MODULE_RENTALS],
        'atendimento' => [CompanyModuleCatalog::MODULE_TICKETS],
    ];

    public function __construct(
        private readonly FinancialTitleSummaryService $titles,
        private readonly FinancialTitleStatusService $titleStatus,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(?string $period = '30d'): array
    {
        $period = in_array($period, ['7d', '30d', '12m'], true) ? $period : '30d';

        if (! tenancy()->initialized) {
            return $this->emptyPayload($period);
        }

        [$start, $end, $prevStart, $prevEnd] = $this->window($period);
        $buckets = $this->buckets($period, $start, $end);
        $labels = array_map(fn (array $bucket) => $bucket['label'], $buckets);

        $receivable = FinancialTitle::query()->where('type', FinancialTitleType::Receivable);
        $summary = $this->titles->summarize($receivable);
        $cancelled = $this->titleStatus->cancelledStatusKey();

        $revenue = $this->settlementTotal($start, $end);
        $revenuePrev = $this->settlementTotal($prevStart, $prevEnd);
        $revenueDelta = $this->delta($revenue, $revenuePrev);
        $revenueSeries = $this->project($buckets, $this->dailySettlements($start, $end));

        $billing = $this->billing($start, $end, $cancelled);
        $billingPrev = $this->billing($prevStart, $prevEnd, $cancelled);
        $billingDelta = $this->delta($billing['total'], $billingPrev['total']);
        $billingSeries = $this->project($buckets, $this->dailyBilling($start, $end, $cancelled));
        $ticketAvg = $billing['count'] > 0 ? round($billing['total'] / $billing['count'], 2) : 0.0;
        $ticketAvgPrev = $billingPrev['count'] > 0 ? round($billingPrev['total'] / $billingPrev['count'], 2) : 0.0;

        $activeRentals = $this->documents(CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->count();
        $newRentals = $this->createdCount(CommercialDocumentType::Rental, $start, $end);
        $newRentalsPrev = $this->createdCount(CommercialDocumentType::Rental, $prevStart, $prevEnd);
        $renewing = $this->documents(CommercialDocumentType::Rental)
            ->where('status', 'renewing')
            ->count();
        $endingToday = $this->documents(CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->whereDate('end_date', now()->toDateString())
            ->count();
        $rentalSeries = $this->project($buckets, $this->dailyCreated(CommercialDocumentType::Rental, $start, $end));

        $fleet = $this->fleet();

        $openOrders = $this->documents(CommercialDocumentType::ServiceOrder)
            ->whereIn('status', self::OPEN_SERVICE_ORDERS)
            ->count();
        $ordersToday = (clone $this->openOrdersQuery())->whereDate('due_at', now()->toDateString())->count();
        $ordersOverdue = (clone $this->openOrdersQuery())
            ->whereNotNull('due_at')
            ->whereDate('due_at', '<', now()->toDateString())
            ->count();
        $ordersNoDue = (clone $this->openOrdersQuery())->whereNull('due_at')->count();
        $orderSeries = $this->project($buckets, $this->dailyCreated(CommercialDocumentType::ServiceOrder, $start, $end));

        $quotations = $this->openCount(CommercialDocumentType::Quotation);
        $proposals = $this->openCount(CommercialDocumentType::Proposal);
        $negotiations = $this->openCount(CommercialDocumentType::Negotiation);
        $staleQuotations = $this->documents(CommercialDocumentType::Quotation)
            ->whereIn('status', self::OPEN_COMMERCIAL)
            ->where('created_at', '<=', now()->subDays(7))
            ->count();
        $conversion = $this->conversionRate(CommercialDocumentType::Quotation, $start, $end);
        $conversionPrev = $this->conversionRate(CommercialDocumentType::Quotation, $prevStart, $prevEnd);
        $quoteSeries = $this->project($buckets, $this->dailyCreated(CommercialDocumentType::Quotation, $start, $end));

        $ticketsOpen = $this->documents(CommercialDocumentType::Ticket)
            ->whereIn('status', [TicketStatus::Open->value, TicketStatus::InProgress->value])
            ->count();
        $ticketsResolved = $this->documents(CommercialDocumentType::Ticket)
            ->where('status', TicketStatus::Resolved->value)
            ->count();
        $slaBreached = count(app(TicketDashboard::class)->slaTicketIds()['breached']);
        $responseLabel = $this->formatDuration($this->averageResponseMinutes($start, $end));
        $ticketSeries = $this->project($buckets, $this->dailyCreated(CommercialDocumentType::Ticket, $start, $end));

        $alerts = $this->alerts(
            overdueCount: (int) $summary['overdue']['count'],
            ordersOverdue: $ordersOverdue,
            staleQuotations: $staleQuotations,
            endingToday: $endingToday,
            slaBreached: $slaBreached,
        );

        $rentalDelta = $this->delta($newRentals, $newRentalsPrev);

        $kpis = [
            $this->kpi('revenue', 'Receita do período', $revenue, 'money', 'emerald', 'coins', $revenueDelta, $revenueSeries),
            $this->kpi('contracts', 'Contratos ativos', $activeRentals, 'number', 'blue', 'file-contract', null, $rentalSeries, 'active_rentals'),
            $this->kpi('assets', 'Equipamentos em uso', $fleet['in_use'], 'number', 'amber', 'truck', null, [$fleet['available'], $fleet['in_use'], $fleet['reserved'], $fleet['maintenance']], 'assets_in_use'),
            $this->kpi('orders', 'OS em aberto', $openOrders, 'number', 'rose', 'screwdriver-wrench', null, $orderSeries, 'os_open'),
        ];

        $modules = [
            $this->module('locacoes', 'Locações', 'Visão geral das locações e contratos.', 'file-contract', 'blue', 'locacoes', [
                $this->stat('Contratos ativos', $activeRentals, 'number', null, 'active_rentals'),
                $this->stat('Novas locações', $newRentals, 'number', $rentalDelta, 'rentals_new', ['period' => $period]),
                $this->stat('Em renovação', $renewing, 'number', null, 'rentals_renewing'),
                $this->stat('Taxa de ocupação', $fleet['occupancy'], 'percent'),
            ], $this->chart('column', '#3b82f6', $labels, $rentalSeries)),
            $this->module('financeiro', 'Financeiro', 'Receitas, contas e indicadores financeiros.', 'coins', 'emerald', 'financeiro', [
                $this->stat('Faturamento', $billing['total'], 'money', $billingDelta, 'receivable_issued', ['period' => $period]),
                $this->stat('Inadimplência', $summary['overdue']['total'], 'money', null, 'receivable_overdue'),
                $this->stat('Contas a vencer', $summary['upcoming']['total'], 'money', null, 'receivable_upcoming'),
                $this->stat('Ticket médio', $ticketAvg, 'money', $this->delta($ticketAvg, $ticketAvgPrev)),
            ], $this->chart('area', '#34d399', $labels, $billingSeries)),
            $this->module('equipamentos', 'Equipamentos', 'Utilização e disponibilidade da frota.', 'truck', 'amber', 'estoque', [
                $this->stat('Disponíveis', $fleet['available'], 'number', null, 'assets_available'),
                $this->stat('Em uso', $fleet['in_use'], 'number', null, 'assets_in_use'),
                $this->stat('Reservados', $fleet['reserved'], 'number', null, 'assets_reserved'),
                $this->stat('Em manutenção', $fleet['maintenance'], 'number', null, 'assets_maintenance'),
            ], [
                'type' => 'columns',
                'color' => '#3b82f6',
                'colors' => ['#93c5fd', '#1d4ed8', '#60a5fa', '#fbbf24'],
                'categories' => ['Disponíveis', 'Em uso', 'Reservados', 'Manutenção'],
                'series' => [$fleet['available'], $fleet['in_use'], $fleet['reserved'], $fleet['maintenance']],
            ]),
            $this->module('manutencao', 'Manutenção', 'Acompanhe as ordens de serviço.', 'screwdriver-wrench', 'rose', 'os', [
                $this->stat('OS abertas', $openOrders, 'number', null, 'os_open'),
                $this->stat('Vencem hoje', $ordersToday, 'number', null, 'os_open_today'),
                $this->stat('Atrasadas', $ordersOverdue, 'number', null, 'os_open_overdue'),
                $this->stat('Sem prazo', $ordersNoDue, 'number', null, 'os_open_no_due'),
            ], $this->chart('column', '#fb7185', $labels, $orderSeries)),
            $this->module('comercial', 'Comercial / CRM', 'Propostas, oportunidades e conversões.', 'handshake', 'violet', 'comercial', [
                $this->stat('Orçamentos abertos', $quotations, 'number', null, 'open_quotations'),
                $this->stat('Conversão do período', $conversion, 'percent', $this->delta($conversion, $conversionPrev)),
                $this->stat('Oportunidades', $negotiations, 'number', null, 'open_negotiations'),
                $this->stat('Propostas', $proposals, 'number', null, 'open_proposals'),
            ], $this->chart('area', '#a78bfa', $labels, $quoteSeries)),
            $this->module('atendimento', 'Atendimento / Operação', 'Chamados, suporte e operação diária.', 'headset', 'sky', 'atendimentos', [
                $this->stat('Tickets abertos', $ticketsOpen, 'number', null, 'tickets_open'),
                $this->stat('Tempo de resposta', $responseLabel, 'text'),
                $this->stat('Aguardando encerramento', $ticketsResolved, 'number', null, 'tickets_resolved'),
                $this->stat('SLA violado', $slaBreached, 'number', null, 'tickets_sla_risk'),
            ], $this->chart('line', '#38bdf8', $labels, $ticketSeries)),
        ];

        $enabled = app(CompanyOnboardingService::class)->enabledModules();
        $kpis = $this->onlyEnabledSections($kpis, 'key', $enabled);
        $modules = $this->onlyEnabledSections($modules, 'id', $enabled);
        $alerts = $this->onlyEnabledSections($alerts, 'id', $enabled);
        $hasRentals = CompanyModuleCatalog::anyModuleEnabled($enabled, [CompanyModuleCatalog::MODULE_RENTALS]);

        return [
            'period' => $period,
            'monthLabel' => now()->locale('pt_BR')->translatedFormat('F \d\e Y'),
            'comparisonLabel' => 'em relação ao período anterior',
            'kpis' => $kpis,
            'modules' => $modules,
            'alerts' => $alerts,
            'summary' => $this->summary(
                $revenue,
                $revenueDelta,
                $hasRentals ? $rentalDelta : null,
                $billingDelta,
                $activeRentals,
                $fleet,
                $openOrders,
                $summary['overdue'],
                $alerts,
                $hasRentals,
                CompanyModuleCatalog::anyModuleEnabled($enabled, [CompanyModuleCatalog::MODULE_SERVICE_ORDERS]),
                CompanyModuleCatalog::anyModuleEnabled($enabled, [CompanyModuleCatalog::MODULE_FINANCIAL]),
                CompanyModuleCatalog::anyModuleEnabled($enabled, self::SECTION_MODULES['revenue']),
            ),
        ];
    }

    /**
     * Remove KPIs, cards e alertas de módulos que a empresa não usa.
     *
     * @param  list<array<string, mixed>>  $sections
     * @param  list<string>|null  $enabled
     * @return list<array<string, mixed>>
     */
    private function onlyEnabledSections(array $sections, string $keyField, ?array $enabled): array
    {
        return array_values(array_filter(
            $sections,
            fn (array $section) => CompanyModuleCatalog::anyModuleEnabled(
                $enabled,
                self::SECTION_MODULES[$section[$keyField] ?? ''] ?? CompanyModuleCatalog::allModuleKeys(),
            ),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPayload(string $period): array
    {
        return [
            'period' => $period,
            'monthLabel' => now()->locale('pt_BR')->translatedFormat('F \d\e Y'),
            'comparisonLabel' => 'em relação ao período anterior',
            'kpis' => [],
            'modules' => [],
            'alerts' => [],
            'summary' => ['highlights' => [], 'bullets' => []],
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon}
     */
    private function window(string $period): array
    {
        $end = now()->endOfDay();

        if ($period === '7d') {
            $start = now()->subDays(6)->startOfDay();
            $prevEnd = $start->copy()->subSecond();
            $prevStart = $prevEnd->copy()->subDays(6)->startOfDay();

            return [$start, $end, $prevStart, $prevEnd];
        }

        if ($period === '12m') {
            $start = now()->subMonths(11)->startOfMonth()->startOfDay();
            $prevEnd = $start->copy()->subSecond();
            $prevStart = $start->copy()->subYear()->startOfMonth()->startOfDay();

            return [$start, $end, $prevStart, $prevEnd];
        }

        $start = now()->subDays(29)->startOfDay();
        $prevEnd = $start->copy()->subSecond();
        $prevStart = $prevEnd->copy()->subDays(29)->startOfDay();

        return [$start, $end, $prevStart, $prevEnd];
    }

    /**
     * @return list<array{label: string, start: Carbon, end: Carbon}>
     */
    private function buckets(string $period, Carbon $start, Carbon $end): array
    {
        $items = [];

        if ($period === '12m') {
            $cursor = $start->copy()->startOfMonth();
            while ($cursor->lte($end)) {
                $bucketEnd = $cursor->copy()->endOfMonth()->endOfDay();
                if ($bucketEnd->gt($end)) {
                    $bucketEnd = $end->copy();
                }
                $items[] = [
                    'label' => ucfirst($cursor->copy()->locale('pt_BR')->translatedFormat('M')),
                    'start' => $cursor->copy()->startOfDay(),
                    'end' => $bucketEnd,
                ];
                $cursor->addMonth();
            }

            return $items;
        }

        $span = $period === '7d' ? 1 : 5;
        $cursor = $start->copy()->startOfDay();

        while ($cursor->lte($end)) {
            $bucketEnd = $cursor->copy()->addDays($span - 1)->endOfDay();
            if ($bucketEnd->gt($end)) {
                $bucketEnd = $end->copy();
            }
            $items[] = [
                'label' => $cursor->copy()->locale('pt_BR')->translatedFormat('d M'),
                'start' => $cursor->copy(),
                'end' => $bucketEnd,
            ];
            $cursor = $bucketEnd->copy()->addSecond()->startOfDay();
        }

        return $items;
    }

    /**
     * @param  list<array{label: string, start: Carbon, end: Carbon}>  $buckets
     * @param  array<string, float|int>  $byDay
     * @return list<float>
     */
    private function project(array $buckets, array $byDay): array
    {
        return array_map(function (array $bucket) use ($byDay) {
            $sum = 0.0;
            $cursor = $bucket['start']->copy()->startOfDay();
            $last = $bucket['end']->copy()->startOfDay();

            while ($cursor->lte($last)) {
                $sum += (float) ($byDay[$cursor->toDateString()] ?? 0);
                $cursor->addDay();
            }

            return round($sum, 2);
        }, $buckets);
    }

    private function documents(CommercialDocumentType $type): Builder
    {
        return CommercialDocument::query()->where('type', $type);
    }

    private function openOrdersQuery(): Builder
    {
        return $this->documents(CommercialDocumentType::ServiceOrder)
            ->whereIn('status', self::OPEN_SERVICE_ORDERS);
    }

    private function createdCount(CommercialDocumentType $type, Carbon $start, Carbon $end): int
    {
        return $this->documents($type)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$start, $end])
            ->count();
    }

    private function openCount(CommercialDocumentType $type): int
    {
        return $this->documents($type)->whereIn('status', self::OPEN_COMMERCIAL)->count();
    }

    private function conversionRate(CommercialDocumentType $type, Carbon $start, Carbon $end): float
    {
        $base = $this->documents($type)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$start, $end]);
        $total = (clone $base)->count();

        if ($total === 0) {
            return 0.0;
        }

        $won = (clone $base)->whereIn('status', ['approved', 'completed', 'active'])->count();

        return round(($won / $total) * 100, 1);
    }

    /**
     * @return array<string, float|int>
     */
    private function dailyCreated(CommercialDocumentType $type, Carbon $start, Carbon $end): array
    {
        $rows = $this->documents($type)
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'day');

        return $this->normalizeDays($rows->all());
    }

    private function settlementTotal(Carbon $start, Carbon $end): float
    {
        return (float) FinancialSettlement::query()
            ->whereHas('title', fn (Builder $query) => $query->where('type', FinancialTitleType::Receivable))
            ->whereDate('settled_at', '>=', $start->toDateString())
            ->whereDate('settled_at', '<=', $end->toDateString())
            ->sum('amount');
    }

    /**
     * @return array<string, float|int>
     */
    private function dailySettlements(Carbon $start, Carbon $end): array
    {
        $rows = FinancialSettlement::query()
            ->whereHas('title', fn (Builder $query) => $query->where('type', FinancialTitleType::Receivable))
            ->whereDate('settled_at', '>=', $start->toDateString())
            ->whereDate('settled_at', '<=', $end->toDateString())
            ->selectRaw('settled_at as day, SUM(amount) as total')
            ->groupBy('settled_at')
            ->pluck('total', 'day');

        return $this->normalizeDays($rows->all());
    }

    /**
     * @return array{total: float, count: int}
     */
    private function billing(Carbon $start, Carbon $end, string $cancelled): array
    {
        $row = FinancialTitle::query()
            ->where('type', FinancialTitleType::Receivable)
            ->where('status', '!=', $cancelled)
            ->whereDate('issue_date', '>=', $start->toDateString())
            ->whereDate('issue_date', '<=', $end->toDateString())
            ->selectRaw('COUNT(*) as qty, COALESCE(SUM(amount), 0) as total')
            ->first();

        return [
            'total' => (float) ($row->total ?? 0),
            'count' => (int) ($row->qty ?? 0),
        ];
    }

    /**
     * @return array<string, float|int>
     */
    private function dailyBilling(Carbon $start, Carbon $end, string $cancelled): array
    {
        $rows = FinancialTitle::query()
            ->where('type', FinancialTitleType::Receivable)
            ->where('status', '!=', $cancelled)
            ->whereDate('issue_date', '>=', $start->toDateString())
            ->whereDate('issue_date', '<=', $end->toDateString())
            ->selectRaw('issue_date as day, SUM(amount) as total')
            ->groupBy('issue_date')
            ->pluck('total', 'day');

        return $this->normalizeDays($rows->all());
    }

    /**
     * @param  array<string|int, float|int|string>  $rows
     * @return array<string, float|int>
     */
    private function normalizeDays(array $rows): array
    {
        $map = [];

        foreach ($rows as $day => $total) {
            $map[substr((string) $day, 0, 10)] = $total;
        }

        return $map;
    }

    /**
     * @return array{available: int, reserved: int, in_use: int, maintenance: int, occupancy: float}
     */
    private function fleet(): array
    {
        $counts = Asset::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $available = (int) ($counts[AssetStatus::Available->value] ?? 0);
        $reserved = (int) ($counts[AssetStatus::Reserved->value] ?? 0);
        $inUse = (int) ($counts[AssetStatus::Allocated->value] ?? 0)
            + (int) ($counts[AssetStatus::WithClient->value] ?? 0);
        $maintenance = (int) ($counts[AssetStatus::Maintenance->value] ?? 0);
        $base = $available + $reserved + $inUse + $maintenance;

        return [
            'available' => $available,
            'reserved' => $reserved,
            'in_use' => $inUse,
            'maintenance' => $maintenance,
            'occupancy' => $base > 0 ? round(($inUse / $base) * 100, 1) : 0.0,
        ];
    }

    private function averageResponseMinutes(Carbon $start, Carbon $end): ?float
    {
        $expr = DB::connection()->getDriverName() === 'sqlite'
            ? 'AVG((julianday(ticket_details.first_responded_at) - julianday(commercial_documents.created_at)) * 1440)'
            : 'AVG(TIMESTAMPDIFF(MINUTE, commercial_documents.created_at, ticket_details.first_responded_at))';

        $minutes = TicketDetail::query()
            ->join('commercial_documents', 'commercial_documents.id', '=', 'ticket_details.commercial_document_id')
            ->where('commercial_documents.type', CommercialDocumentType::Ticket->value)
            ->whereNull('commercial_documents.deleted_at')
            ->whereNotNull('ticket_details.first_responded_at')
            ->whereBetween('commercial_documents.created_at', [$start, $end])
            ->selectRaw($expr.' as minutes')
            ->value('minutes');

        return $minutes === null ? null : (float) $minutes;
    }

    private function formatDuration(?float $minutes): string
    {
        if ($minutes === null || $minutes < 0) {
            return '—';
        }

        $rounded = (int) round($minutes);

        if ($rounded < 60) {
            return $rounded.' min';
        }

        $hours = intdiv($rounded, 60);
        $rest = $rounded % 60;

        return $rest === 0 ? $hours.'h' : $hours.'h '.str_pad((string) $rest, 2, '0', STR_PAD_LEFT).'min';
    }

    private function delta(float|int $current, float|int $previous): ?float
    {
        if ((float) $previous === 0.0) {
            return (float) $current === 0.0 ? 0.0 : null;
        }

        return round((((float) $current - (float) $previous) / abs((float) $previous)) * 100, 1);
    }

    /**
     * @param  list<float|int>  $sparkline
     * @return array<string, mixed>
     */
    private function kpi(
        string $key,
        string $label,
        float|int $value,
        string $format,
        string $tone,
        string $icon,
        ?float $delta,
        array $sparkline,
        ?string $scope = null,
    ): array {
        return array_filter([
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'format' => $format,
            'tone' => $tone,
            'icon' => $icon,
            'delta' => $delta,
            'sparkline' => array_values($sparkline),
            'drilldownScope' => $scope,
        ], fn ($item) => $item !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function stat(
        string $label,
        float|int|string $value,
        string $format = 'number',
        ?float $delta = null,
        ?string $scope = null,
        array $params = [],
    ): array {
        return array_filter([
            'label' => $label,
            'value' => $value,
            'format' => $format,
            'delta' => $delta,
            'drilldownScope' => $scope,
            'drilldownParams' => $params === [] ? null : $params,
        ], fn ($item) => $item !== null);
    }

    /**
     * @param  list<array<string, mixed>>  $stats
     * @param  array<string, mixed>  $chart
     * @return array<string, mixed>
     */
    private function module(
        string $id,
        string $title,
        string $subtitle,
        string $icon,
        string $tone,
        string $tabId,
        array $stats,
        array $chart,
    ): array {
        return [
            'id' => $id,
            'title' => $title,
            'subtitle' => $subtitle,
            'icon' => $icon,
            'tone' => $tone,
            'tabId' => $tabId,
            'stats' => $stats,
            'chart' => $chart,
        ];
    }

    /**
     * @param  list<string>  $categories
     * @param  list<float|int>  $series
     * @return array<string, mixed>
     */
    private function chart(string $type, string $color, array $categories, array $series): array
    {
        return [
            'type' => $type,
            'color' => $color,
            'categories' => $categories,
            'series' => $series,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function alerts(
        int $overdueCount,
        int $ordersOverdue,
        int $staleQuotations,
        int $endingToday,
        int $slaBreached,
    ): array {
        $items = [];

        if ($overdueCount > 0) {
            $items[] = $this->alert('financeiro', 'Financeiro', 'coins', 'emerald', $this->phrase($overdueCount, 'título vencido', 'títulos vencidos'), 'alta', 'receivable_overdue');
        }

        if ($ordersOverdue > 0) {
            $items[] = $this->alert('manutencao', 'Manutenção', 'screwdriver-wrench', 'rose', $this->phrase($ordersOverdue, 'ordem atrasada', 'ordens atrasadas'), 'alta', 'os_open_overdue');
        }

        if ($slaBreached > 0) {
            $items[] = $this->alert('atendimento', 'Atendimento', 'headset', 'sky', $this->phrase($slaBreached, 'chamado estourou o prazo', 'chamados estouraram o prazo'), 'alta', 'tickets_sla_risk');
        }

        if ($staleQuotations > 0) {
            $items[] = $this->alert('comercial', 'Comercial', 'handshake', 'violet', $this->phrase($staleQuotations, 'orçamento sem retorno há mais de 7 dias', 'orçamentos sem retorno há mais de 7 dias'), 'media', 'quotations_stale');
        }

        if ($endingToday > 0) {
            $items[] = $this->alert('locacoes', 'Locações', 'file-contract', 'blue', $this->phrase($endingToday, 'contrato vence hoje', 'contratos vencem hoje'), 'media', 'rentals_ending_today');
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function alert(
        string $id,
        string $module,
        string $icon,
        string $tone,
        string $message,
        string $severity,
        string $scope,
    ): array {
        return [
            'id' => $id,
            'module' => $module,
            'icon' => $icon,
            'tone' => $tone,
            'message' => $message,
            'severity' => $severity,
            'drilldownScope' => $scope,
        ];
    }

    /**
     * @param  array{available: int, reserved: int, in_use: int, maintenance: int, occupancy: float}  $fleet
     * @param  array{count: int, total: float}  $overdue
     * @param  list<array<string, mixed>>  $alerts
     * @return array{highlights: list<array<string, mixed>>, bullets: list<string>}
     */
    private function summary(
        float $revenue,
        ?float $revenueDelta,
        ?float $rentalDelta,
        ?float $billingDelta,
        int $activeRentals,
        array $fleet,
        int $openOrders,
        array $overdue,
        array $alerts,
        bool $hasRentals = true,
        bool $hasServiceOrders = true,
        bool $hasFinancial = true,
        bool $hasRevenue = true,
    ): array {
        $attention = $alerts[0] ?? null;
        $best = $this->bestPerformance($revenueDelta, $billingDelta, $rentalDelta, $revenue);

        $highlights = array_values(array_filter([
            [
                'id' => 'best',
                'label' => 'Melhor desempenho',
                'title' => $best['title'],
                'detail' => $best['detail'],
                'icon' => 'trophy',
                'tone' => 'emerald',
            ],
            [
                'id' => 'attention',
                'label' => 'Atenção requerida',
                'title' => $attention['module'] ?? 'Operação',
                'detail' => $attention['message'] ?? 'Nenhum alerta no momento',
                'icon' => 'triangle-exclamation',
                'tone' => $attention ? 'rose' : 'emerald',
            ],
            [
                'id' => 'growth',
                'label' => 'Crescimento geral',
                'title' => $revenueDelta !== null
                    ? $this->signedPercent($revenueDelta)
                    : ($revenue > 0 ? $this->money($revenue) : 'Sem variação'),
                'detail' => 'receita recebida no período',
                'icon' => 'chart-line',
                'tone' => 'blue',
            ],
        ], fn (array $highlight) => $hasRevenue || ! in_array($highlight['id'], ['best', 'growth'], true)));

        $bullets = [];
        if ($hasRevenue) {
            $bullets[] = $revenue > 0
                ? 'A receita recebida foi de '.$this->money($revenue).($revenueDelta === null ? '.' : ', '.$this->signedPercent($revenueDelta).'.')
                : 'Não houve recebimentos neste período.';
        }
        if ($hasRentals) {
            $bullets[] = $this->phrase($activeRentals, 'contrato de locação ativo', 'contratos de locação ativos').'.';
        }

        if ($hasRentals && $fleet['occupancy'] > 0) {
            $bullets[] = 'A ocupação da frota está em '.number_format($fleet['occupancy'], 1, ',', '.').'%, com '.$this->phrase($fleet['in_use'], 'equipamento em uso', 'equipamentos em uso').'.';
        }

        if ($hasFinancial && (int) $overdue['count'] > 0) {
            $bullets[] = $this->phrase((int) $overdue['count'], 'título a receber vencido', 'títulos a receber vencidos').', somando '.$this->money((float) $overdue['total']).'.';
        } elseif ($hasServiceOrders && $openOrders > 0) {
            $bullets[] = $this->phrase($openOrders, 'ordem de serviço em aberto', 'ordens de serviço em aberto').'.';
        }

        return [
            'highlights' => $highlights,
            'bullets' => array_slice($bullets, 0, 4),
        ];
    }

    /**
     * @return array{title: string, detail: string}
     */
    private function bestPerformance(?float $revenueDelta, ?float $billingDelta, ?float $rentalDelta, float $revenue): array
    {
        $options = array_values(array_filter([
            $revenueDelta === null ? null : ['title' => 'Financeiro', 'delta' => $revenueDelta, 'detail' => $this->signedPercent($revenueDelta).' na receita'],
            $billingDelta === null ? null : ['title' => 'Financeiro', 'delta' => $billingDelta, 'detail' => $this->signedPercent($billingDelta).' no faturamento'],
            $rentalDelta === null ? null : ['title' => 'Locações', 'delta' => $rentalDelta, 'detail' => $this->signedPercent($rentalDelta).' em novas locações'],
        ]));

        if ($options === []) {
            if ($revenue > 0) {
                return ['title' => 'Financeiro', 'detail' => $this->money($revenue).' recebidos'];
            }

            return ['title' => 'Operação', 'detail' => 'Sem base de comparação no período anterior'];
        }

        usort($options, fn (array $left, array $right) => $right['delta'] <=> $left['delta']);

        return [
            'title' => $options[0]['title'],
            'detail' => $options[0]['detail'],
        ];
    }

    private function phrase(int $count, string $singular, string $plural): string
    {
        return number_format($count, 0, ',', '.').' '.($count === 1 ? $singular : $plural);
    }

    private function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }

    private function signedPercent(float $delta): string
    {
        $sign = $delta > 0 ? '+' : '';

        return $sign.number_format($delta, 1, ',', '.').'%';
    }
}
