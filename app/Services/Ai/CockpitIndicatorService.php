<?php

namespace App\Services\Ai;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\FinancialTitle;
use App\Services\Cockpit\CockpitDrilldownService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Services\Cockpit\CockpitTabRegistry;
use App\Services\Financial\FinancialTitleStatusService;
use App\Services\Financial\FinancialTitleSummaryService;
use App\Services\Fiscal\BillingCycleSummaryService;
use App\Services\Operation\SlaCalculator;
use App\Support\Status\StatusDefinitionJoin;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CockpitIndicatorService
{
    public function __construct(
        private readonly CockpitTabRegistry $tabs,
        private readonly CockpitDrilldownService $drilldown,
        private readonly FinancialTitleSummaryService $financialSummary,
        private readonly FinancialTitleStatusService $titleStatus,
        private readonly BillingCycleSummaryService $billingSummary,
        private readonly SlaCalculator $sla,
        private readonly CockpitProductChartService $productCharts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function todayAgenda(): array
    {
        if (! tenancy()->initialized) {
            return ['error' => 'Tenant não inicializado.'];
        }

        $today = now()->toDateString();
        $openStatuses = $this->titleStatus->openForSettlementKeys();

        $receivableToday = FinancialTitle::query()
            ->where('type', FinancialTitleType::Receivable)
            ->whereIn('status', $openStatuses)
            ->whereDate('due_date', $today)
            ->selectRaw('COUNT(*) as count, COALESCE(SUM('.FinancialTitle::outstandingBalanceSql().'), 0) as total')
            ->first();

        $payableToday = FinancialTitle::query()
            ->where('type', FinancialTitleType::Payable)
            ->whereIn('status', $openStatuses)
            ->whereDate('due_date', $today)
            ->selectRaw('COUNT(*) as count, COALESCE(SUM('.FinancialTitle::outstandingBalanceSql().'), 0) as total')
            ->first();

        $rentalsExpiring = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->whereBetween('end_date', [$today, now()->addDays(7)->toDateString()])
            ->count();

        $osToday = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereIn('status', ['open', 'in_progress', 'waiting_parts'])
            ->whereBetween('due_at', [now()->startOfDay(), now()->endOfDay()])
            ->count();

        $slaAtRisk = 0;
        $activeTickets = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->whereNotIn('status', ['closed', 'cancelled'])
            ->with(['branch.attendanceWindows', 'branch.holidays', 'ticketDetails'])
            ->get(['id', 'status', 'branch_id', 'created_at']);

        foreach ($activeTickets as $ticket) {
            $details = $ticket->ticketDetails;
            $branch = $ticket->branch;

            if (! $details || ! $branch) {
                continue;
            }

            if ($this->sla->aggregateState($ticket, $details, $branch) === 'at_risk') {
                $slaAtRisk++;
            }
        }

        return [
            'date' => $today,
            'receivable_due_today' => ['count' => (int) ($receivableToday->count ?? 0), 'total' => (float) ($receivableToday->total ?? 0)],
            'payable_due_today' => ['count' => (int) ($payableToday->count ?? 0), 'total' => (float) ($payableToday->total ?? 0)],
            'rentals_expiring_7_days' => $rentalsExpiring,
            'service_orders_due_today' => $osToday,
            'tickets_sla_at_risk' => $slaAtRisk,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function tabMetrics(string $tabId): array
    {
        return $this->tabs->metrics($tabId);
    }

    /**
     * @return array<string, mixed>
     */
    public function drilldown(string $scope): array
    {
        return $this->drilldown->resolve($scope);
    }

    /**
     * @return array<string, mixed>
     */
    public function financialSummary(?string $type = null): array
    {
        $receivable = $this->financialSummary->summarize(
            FinancialTitle::query()->where('type', FinancialTitleType::Receivable),
        );
        $payable = $this->financialSummary->summarize(
            FinancialTitle::query()->where('type', FinancialTitleType::Payable),
        );

        return match ($type) {
            'receivable' => ['receivable' => $receivable],
            'payable' => ['payable' => $payable],
            default => ['receivable' => $receivable, 'payable' => $payable],
        };
    }

    /**
     * @return array{from: string, to: string, label: string}
     */
    public function resolveRelativeDate(string $phrase, string $timezone): array
    {
        $phrase = mb_strtolower(trim($phrase));
        $now = now()->timezone($timezone);

        if (preg_match('/^(?:últimos?|ultimos?)\s+(\d+)\s+dias?$/u', $phrase, $matches)) {
            $days = max(1, (int) $matches[1]);

            return [
                'from' => $now->copy()->subDays($days - 1)->toDateString(),
                'to' => $now->toDateString(),
                'label' => "Últimos {$days} dias",
            ];
        }

        if (preg_match('/^(?:últimos?|ultimos?)\s+(\d+)\s+m[eê]s(?:es)?$/u', $phrase, $matches)) {
            $months = max(1, (int) $matches[1]);

            return [
                'from' => $now->copy()->subMonthsNoOverflow($months - 1)->startOfMonth()->toDateString(),
                'to' => $now->toDateString(),
                'label' => "Últimos {$months} meses",
            ];
        }

        if (($explicit = $this->resolveExplicitPeriod($phrase, $now)) !== null) {
            return $explicit;
        }

        if ($this->matchesAllTimePhrase($phrase)) {
            return [
                'from' => $this->salesFirstSaleDate(),
                'to' => $now->toDateString(),
                'label' => 'Todo o histórico',
                'all_time' => true,
            ];
        }

        return match ($phrase) {
            'hoje', 'today' => [
                'from' => $now->toDateString(),
                'to' => $now->toDateString(),
                'label' => 'Hoje',
            ],
            'ontem', 'yesterday' => [
                'from' => $now->copy()->subDay()->toDateString(),
                'to' => $now->copy()->subDay()->toDateString(),
                'label' => 'Ontem',
            ],
            'esta semana', 'this week' => [
                'from' => $now->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
                'to' => $now->copy()->endOfWeek(Carbon::SUNDAY)->toDateString(),
                'label' => 'Esta semana',
            ],
            'semana passada', 'last week' => [
                'from' => $now->copy()->subWeek()->startOfWeek(Carbon::MONDAY)->toDateString(),
                'to' => $now->copy()->subWeek()->endOfWeek(Carbon::SUNDAY)->toDateString(),
                'label' => 'Semana passada',
            ],
            'este mês', 'this month' => [
                'from' => $now->copy()->startOfMonth()->toDateString(),
                'to' => $now->copy()->endOfMonth()->toDateString(),
                'label' => 'Este mês',
            ],
            'mês passado', 'last month' => [
                'from' => $now->copy()->subMonth()->startOfMonth()->toDateString(),
                'to' => $now->copy()->subMonth()->endOfMonth()->toDateString(),
                'label' => 'Mês passado',
            ],
            'últimos 7 dias', 'last 7 days' => [
                'from' => $now->copy()->subDays(6)->toDateString(),
                'to' => $now->toDateString(),
                'label' => 'Últimos 7 dias',
            ],
            'últimos 30 dias', 'last 30 days' => [
                'from' => $now->copy()->subDays(29)->toDateString(),
                'to' => $now->toDateString(),
                'label' => 'Últimos 30 dias',
            ],
            'este ano', 'this year' => [
                'from' => $now->copy()->startOfYear()->toDateString(),
                'to' => $now->copy()->endOfYear()->toDateString(),
                'label' => 'Este ano',
            ],
            'ano passado', 'last year' => [
                'from' => $now->copy()->subYear()->startOfYear()->toDateString(),
                'to' => $now->copy()->subYear()->endOfYear()->toDateString(),
                'label' => 'Ano passado',
            ],
            default => throw new \InvalidArgumentException("Período relativo desconhecido: {$phrase}"),
        };
    }

    /**
     * Ano ("2026", "em 2026", "ano de 2026") ou mês ("março", "março de 2026", "em novembro/2025").
     *
     * @return array{from: string, to: string, label: string}|null
     */
    private function resolveExplicitPeriod(string $phrase, Carbon $now): ?array
    {
        $phrase = trim((string) preg_replace('/^(?:em|no|na|de|do|durante)\s+/u', '', $phrase));

        if (preg_match('/^(?:(?:o\s+)?ano\s+(?:de\s+)?)?(\d{4})$/u', $phrase, $matches)) {
            $year = (int) $matches[1];
            $start = $now->copy()->setDate($year, 1, 1)->startOfDay();

            return [
                'from' => $start->toDateString(),
                'to' => $start->copy()->endOfYear()->toDateString(),
                'label' => "Ano de {$year}",
            ];
        }

        $months = [
            'janeiro' => 1, 'fevereiro' => 2, 'março' => 3, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6,
            'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12,
        ];

        if (preg_match('/^(?:m[eê]s\s+de\s+)?([a-zç]+)(?:\s*(?:de|\/)\s*(\d{4}))?$/u', $phrase, $matches) && isset($months[$matches[1]])) {
            $year = isset($matches[2]) ? (int) $matches[2] : $now->year;
            $start = $now->copy()->setDate($year, $months[$matches[1]], 1)->startOfDay();

            return [
                'from' => $start->toDateString(),
                'to' => $start->copy()->endOfMonth()->toDateString(),
                'label' => ucfirst($matches[1])." de {$year}",
            ];
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    public function supportedRelativeDatePhrases(): array
    {
        return [
            'hoje', 'ontem', 'esta semana', 'semana passada', 'este mês', 'mês passado',
            'últimos 7 dias', 'últimos 30 dias', 'últimos N dias (ex.: últimos 60 dias)', 'últimos N meses',
            'ano explícito (ex.: 2026)', 'mês explícito (ex.: março de 2026, novembro)',
            'este ano', 'ano passado', 'todo o histórico', 'desde a primeira venda', 'desde o início',
        ];
    }

    public function salesFirstSaleDate(): ?string
    {
        if (! tenancy()->initialized) {
            return null;
        }

        $date = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereNotIn('status', ['cancelled'])
            ->whereNull('deleted_at')
            ->min(DB::raw('DATE(COALESCE(issue_date, created_at))'));

        return $date ?: null;
    }

    private function matchesAllTimePhrase(string $phrase): bool
    {
        return (bool) preg_match(
            '/^(?:todo o histórico|histórico completo|desde o início|desde o inicio|desde sempre|all time|total geral|independente do período|independente do periodo)$/u',
            $phrase,
        ) || (bool) preg_match('/(desde|from).*(primeir|início|inicio|sempre|histórico|historico)/u', $phrase)
            || (bool) preg_match('/(?:todas?|tudo).*(vendas?)/u', $phrase);
    }

    /**
     * @return array{id: string, number: ?string, date: ?string, total: float, partner_name: ?string, status: string, status_label: string}|null
     */
    public function salesFirstSaleDetail(): ?array
    {
        if (! tenancy()->initialized) {
            return null;
        }

        $document = CommercialDocument::query()
            ->where('commercial_documents.type', CommercialDocumentType::Sale)
            ->whereNotIn('commercial_documents.status', ['cancelled'])
            ->whereNull('commercial_documents.deleted_at')
            ->tap(fn ($query) => StatusDefinitionJoin::apply($query, EntityType::Sale))
            ->with(['parties' => fn ($query) => $query->whereIn('role', ['customer', 'client'])->with('partner:id,name')])
            ->orderByRaw('DATE(COALESCE(commercial_documents.issue_date, commercial_documents.created_at)) ASC')
            ->orderBy('commercial_documents.created_at')
            ->first([
                'commercial_documents.id', 'commercial_documents.number', 'commercial_documents.total',
                'commercial_documents.issue_date', 'commercial_documents.created_at', 'commercial_documents.status',
                StatusDefinitionJoin::labelColumn('commercial_documents.status'),
            ]);

        if (! $document) {
            return null;
        }

        $date = $document->issue_date ?? $document->created_at;

        return [
            'id' => $document->id,
            'number' => $document->number,
            'date' => $date?->toDateString(),
            'total' => (float) $document->total,
            'partner_name' => $document->parties->first()?->partner?->name,
            'status' => (string) $document->status,
            'status_label' => (string) $document->status_label,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function queryFinancialTitles(
        string $type,
        ?string $from,
        ?string $to,
        int $limit = 20,
        string $order = 'asc',
    ): array {
        $titleType = $type === 'payable' ? FinancialTitleType::Payable : FinancialTitleType::Receivable;

        $query = FinancialTitle::query()
            ->where('financial_titles.type', $titleType)
            ->where('financial_titles.status', '!=', $this->titleStatus->cancelledStatusKey());

        if ($from) {
            $query->whereDate('financial_titles.due_date', '>=', $from);
        }

        if ($to) {
            $query->whereDate('financial_titles.due_date', '<=', $to);
        }

        $query->orderBy('financial_titles.due_date', $order === 'desc' ? 'desc' : 'asc');

        StatusDefinitionJoin::apply($query, EntityType::FinancialTitle);

        return $query->limit($limit)->get([
            'financial_titles.id', 'financial_titles.description', 'financial_titles.amount',
            'financial_titles.due_date', 'financial_titles.status', 'financial_titles.type',
            StatusDefinitionJoin::labelColumn('financial_titles.status'),
        ])
            ->map(fn ($row) => $row->only(['id', 'description', 'amount', 'due_date', 'status', 'status_label', 'type']))
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function queryCommercialDocuments(string $docType, ?string $from, ?string $to, int $limit = 20): array
    {
        $query = CommercialDocument::query()
            ->orderByRaw('DATE(COALESCE(commercial_documents.issue_date, commercial_documents.created_at)) DESC');

        if ($docType !== '' && $docType !== 'all') {
            $query->where('commercial_documents.type', $docType);
        }

        if ($from) {
            $query->whereRaw('DATE(COALESCE(commercial_documents.issue_date, commercial_documents.created_at)) >= ?', [$from]);
        }

        if ($to) {
            $query->whereRaw('DATE(COALESCE(commercial_documents.issue_date, commercial_documents.created_at)) <= ?', [$to]);
        }

        StatusDefinitionJoin::applyForCommercialDocuments($query);

        return $query->limit($limit)->get([
            'commercial_documents.id', 'commercial_documents.number', 'commercial_documents.type',
            'commercial_documents.status', 'commercial_documents.issue_date', 'commercial_documents.created_at',
            'commercial_documents.total', StatusDefinitionJoin::labelColumn('commercial_documents.status'),
        ])
            ->map(fn ($row) => [
                'id' => $row->id,
                'number' => $row->number,
                'type' => $row->type,
                'status' => $row->status,
                'status_label' => $row->status_label,
                'issue_date' => ($row->issue_date ?? $row->created_at)?->toDateString(),
                'total' => (float) $row->total,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function billingSummary(?string $from = null, ?string $to = null): array
    {
        $query = BillingCycle::query();

        if ($from && $to) {
            $query->where(function (Builder $builder) use ($from, $to): void {
                $builder->whereBetween('due_date', [$from, $to])
                    ->orWhere(function (Builder $inner) use ($from, $to): void {
                        $inner->whereDate('period_start', '<=', $to)
                            ->whereDate('period_end', '>=', $from);
                    });
            });

            return array_merge(
                ['period' => ['from' => $from, 'to' => $to]],
                $this->billingSummary->summarize($query, from: $from, to: $to),
            );
        }

        return $this->billingSummary->summarize($query);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function querySaleProducts(?string $from, ?string $to, int $limit = 20): array
    {
        $query = CommercialDocumentItem::query()
            ->selectRaw('products.name as product_name, products.sku, SUM(commercial_document_items.quantity) as quantity, SUM(commercial_document_items.total) as total')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->join('products', 'products.id', '=', 'commercial_document_items.product_id')
            ->where('commercial_documents.type', CommercialDocumentType::Sale)
            ->whereNotIn('commercial_documents.status', ['cancelled'])
            ->whereNull('commercial_documents.deleted_at')
            ->groupBy('products.id', 'products.name', 'products.sku')
            ->orderByDesc('total');

        if ($from) {
            $query->whereRaw('DATE(COALESCE(commercial_documents.issue_date, commercial_documents.created_at)) >= ?', [$from]);
        }

        if ($to) {
            $query->whereRaw('DATE(COALESCE(commercial_documents.issue_date, commercial_documents.created_at)) <= ?', [$to]);
        }

        return $query->limit($limit)->get()->map(fn ($row) => [
            'product_name' => $row->product_name,
            'sku' => $row->sku,
            'quantity' => (float) $row->quantity,
            'total' => (float) $row->total,
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function topSellingProducts(int $days = 30, int $limit = 5, string $sort = 'value'): array
    {
        $items = $this->productCharts->topByDocumentTypes([CommercialDocumentType::Sale], $days, $limit);

        if ($sort === 'quantity') {
            $items = collect($items)->sortByDesc('quantity')->values()->take($limit)->all();
        }

        $top = $items[0] ?? null;

        return [
            'period_days' => $days,
            'sort' => $sort,
            'top_product' => $top,
            'items' => $items,
        ];
    }

    /**
     * @return array{period: array{from: ?string, to: ?string}, sales_count: int, sales_total: float}
     */
    public function salesSummaryForPeriod(?string $from, ?string $to): array
    {
        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereNotIn('status', ['cancelled'])
            ->whereNull('deleted_at');

        if ($from) {
            $query->whereRaw('DATE(COALESCE(issue_date, created_at)) >= ?', [$from]);
        }

        if ($to) {
            $query->whereRaw('DATE(COALESCE(issue_date, created_at)) <= ?', [$to]);
        }

        $stats = $query
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(total), 0) as total')
            ->first();

        return [
            'period' => ['from' => $from, 'to' => $to],
            'sales_count' => (int) ($stats->count ?? 0),
            'sales_total' => (float) ($stats->total ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function tabWidgetSummary(string $tabId): array
    {
        $payload = $this->tabs->metrics($tabId);

        return [
            'tab_id' => $payload['tabId'] ?? $tabId,
            'widgets' => collect($payload['widgets'] ?? [])->map(fn ($w) => [
                'key' => $w['key'] ?? null,
                'label' => $w['label'] ?? null,
                'value' => $w['value'] ?? null,
                'count' => $w['count'] ?? null,
                'format' => $w['format'] ?? null,
            ])->values()->all(),
            'loaded_at' => $payload['loadedAt'] ?? now()->toIso8601String(),
        ];
    }
}
