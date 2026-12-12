<?php

namespace App\Services\Cockpit;

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FieldVisitStatus;
use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Enums\ServiceOrderPriority;
use App\Enums\StockMovementType;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Inspection;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Financial\FinancialTitleStatusService;
use App\Services\Financial\FinancialTitleSummaryService;
use App\Services\Operation\SlaCalculator;
use App\Services\Operation\TicketDashboard;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Activation\ActivationOperationalScope;
use App\Support\Fiscal\BillingCycleBillability;
use App\Support\Tql\CommercialDocumentTqlFields;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

class CockpitDrilldownService
{
    public function __construct(
        private readonly FinancialTitleSummaryService $summaryService,
        private readonly FinancialTitleStatusService $titleStatus,
        private readonly SlaCalculator $sla,
        private readonly CockpitProductChartService $productCharts,
        private readonly StatusService $statusService,
        private readonly SimpleFieldQlService $tql,
    ) {}

    /**
     * Chaves em aberto para baixa — as mesmas do KPI do cockpit.
     * Garante `open`/`partial` do catálogo padrão mesmo se o tenant omitir.
     *
     * @return list<string>
     */
    public function openFinancialStatusKeys(): array
    {
        $keys = $this->titleStatus->openForSettlementKeys();

        foreach (['open', 'partial'] as $default) {
            if (! in_array($default, $keys, true)) {
                $keys[] = $default;
            }
        }

        return $keys;
    }

    /**
     * @return array<int, array{scope: string, description: string}>
     */
    public function scopeCatalog(): array
    {
        $gate = app(CockpitModuleGate::class);

        return array_values(array_filter([
            ['scope' => 'receivable_overdue', 'description' => 'Títulos a receber vencidos'],
            ['scope' => 'receivable_due_today', 'description' => 'Títulos a receber com vencimento hoje'],
            ['scope' => 'receivable_upcoming', 'description' => 'Títulos a receber a vencer'],
            ['scope' => 'receivable_upcoming_7d', 'description' => 'Títulos a receber vencendo em 7 dias'],
            ['scope' => 'payable_upcoming_7d', 'description' => 'Títulos a pagar vencendo em 7 dias'],
            ['scope' => 'receivable_received', 'description' => 'Títulos a receber recebidos'],
            ['scope' => 'payable_overdue', 'description' => 'Títulos a pagar vencidos'],
            ['scope' => 'payable_due_today', 'description' => 'Títulos a pagar com vencimento hoje'],
            ['scope' => 'payable_upcoming', 'description' => 'Títulos a pagar a vencer'],
            ['scope' => 'payable_received', 'description' => 'Títulos a pagar pagos'],
            ['scope' => 'active_rentals', 'description' => 'Locações ativas'],
            ['scope' => 'rentals_new', 'description' => 'Locações criadas no período (period=7d|30d|12m)'],
            ['scope' => 'rentals_renewing', 'description' => 'Locações em renovação'],
            ['scope' => 'rentals_ending_today', 'description' => 'Locações ativas que terminam hoje'],
            ['scope' => 'rentals_expiring', 'description' => 'Locações a vencer em breve'],
            ['scope' => 'rentals_overdue', 'description' => 'Locações ativas com data de fim vencida'],
            ['scope' => 'receivable_issued', 'description' => 'Títulos a receber emitidos no período (period=7d|30d|12m)'],
            ['scope' => 'open_shipments', 'description' => 'Envios abertos'],
            ['scope' => 'open_returns', 'description' => 'Retornos abertos'],
            ['scope' => 'sales_today', 'description' => 'Vendas de hoje (detalhe)'],
            ['scope' => 'sales_month', 'description' => 'Vendas do mês (detalhe)'],
            ['scope' => 'sales_top_products', 'description' => 'Ranking de produtos mais vendidos'],
            ['scope' => 'top_selling_products', 'description' => 'Alias de sales_top_products'],
            ['scope' => 'sales_pending', 'description' => 'Vendas pendentes de aprovação, sem os rascunhos'],
            ['scope' => 'sale_returns', 'description' => 'Devoluções de venda em aberto'],
            ['scope' => 'tickets_open', 'description' => 'Chamados abertos'],
            ['scope' => 'tickets_sla_risk', 'description' => 'Chamados com SLA violado (inclui médias de atraso)'],
            ['scope' => 'tickets_resolved', 'description' => 'Chamados resolvidos'],
            ['scope' => 'stock_zero', 'description' => 'Produtos com saldo zerado ou negativo'],
            ['scope' => 'stock_reserved', 'description' => 'Produtos com estoque reservado'],
            ['scope' => 'stock_movements_week', 'description' => 'Movimentações de estoque na semana'],
            ['scope' => 'partners_count', 'description' => 'Parceiros cadastrados'],
            ['scope' => 'products_count', 'description' => 'Produtos cadastrados'],
            ['scope' => 'assets_available', 'description' => 'Equipamentos disponíveis'],
            ['scope' => 'assets_in_use', 'description' => 'Equipamentos em uso (alocados ou com cliente)'],
            ['scope' => 'assets_reserved', 'description' => 'Equipamentos reservados'],
            ['scope' => 'assets_maintenance', 'description' => 'Equipamentos em manutenção'],
            ['scope' => 'billing_pending', 'description' => 'Ciclos de faturamento pendentes'],
            ['scope' => 'billing_due_month', 'description' => 'Faturamento com vencimento no mês'],
            ['scope' => 'fiscal_pending', 'description' => 'NF-e, NFS-e e NFC-e pendentes de emissão'],
            ['scope' => 'os_overdue', 'description' => 'Ordens de serviço atrasadas'],
            ['scope' => 'os_today', 'description' => 'Ordens de serviço para hoje'],
            ['scope' => 'os_open', 'description' => 'Ordens de serviço abertas'],
            ['scope' => 'os_open_today', 'description' => 'Ordens de serviço abertas que vencem hoje'],
            ['scope' => 'os_open_overdue', 'description' => 'Ordens de serviço abertas e atrasadas'],
            ['scope' => 'os_open_no_due', 'description' => 'Ordens de serviço abertas sem prazo'],
            ['scope' => 'quotations_stale', 'description' => 'Orçamentos abertos sem retorno há mais de 7 dias'],
            ['scope' => 'field_visits_today', 'description' => 'Visitas de campo agendadas para hoje'],
            ['scope' => 'field_visits_overdue', 'description' => 'Visitas de campo atrasadas'],
            ['scope' => 'field_visits_tomorrow', 'description' => 'Visitas de campo agendadas para amanhã'],
            ['scope' => 'field_visits_active', 'description' => 'Visitas em execução (deslocamento, andamento ou pausa)'],
            ['scope' => 'field_visits_impeded', 'description' => 'Visitas impedidas'],
            ['scope' => 'field_sla_risk', 'description' => 'Visitas com SLA de despacho ou no local em risco'],
            ['scope' => 'field_visits_completed_today', 'description' => 'Visitas concluídas hoje'],
        ], fn (array $item) => $gate->allows($item['scope'])));
    }

    /**
     * @return array{
     *     scope: string,
     *     title: string,
     *     columns: array<int, array{key: string, label: string, format?: string}>,
     *     rows: array<int, array<string, mixed>>,
     *     listRoute: string,
     *     listParams: array<string, mixed>
     * }
     */
    public function resolve(string $scope, ?string $period = null): array
    {
        if (! tenancy()->initialized) {
            throw new InvalidArgumentException('Tenant não inicializado.');
        }

        if (! app(CockpitModuleGate::class)->allows($scope)) {
            throw new InvalidArgumentException("Indicador indisponível para os módulos da empresa: {$scope}");
        }

        return match ($scope) {
            'receivable_overdue', 'receivable_due_today', 'receivable_upcoming', 'receivable_received' => $this->financialDrilldown(FinancialTitleType::Receivable, $scope, 'financial.titles.receivable'),
            'receivable_upcoming_7d' => $this->financialUpcomingWithinDaysDrilldown(FinancialTitleType::Receivable, $scope, 'financial.titles.receivable', 7),
            'payable_overdue', 'payable_due_today', 'payable_upcoming', 'payable_received' => $this->financialDrilldown(FinancialTitleType::Payable, $scope, 'financial.titles.payable'),
            'payable_upcoming_7d' => $this->financialUpcomingWithinDaysDrilldown(FinancialTitleType::Payable, $scope, 'financial.titles.payable', 7),
            'active_rentals' => $this->commercialDrilldown(CommercialDocumentType::Rental, 'Locações ativas', 'commercial.rentals.index', 'status = "active"'),
            'rentals_new' => $this->rentalsCreatedDrilldown($period),
            'rentals_renewing' => $this->commercialDrilldown(CommercialDocumentType::Rental, 'Locações em renovação', 'commercial.rentals.index', 'status = "renewing"'),
            'rentals_ending_today' => $this->rentalsEndingTodayDrilldown(),
            'rentals_expiring' => $this->rentalsExpiringDrilldown(),
            'rentals_overdue' => $this->rentalsOverdueDrilldown(),
            'receivable_issued' => $this->receivableIssuedDrilldown($period),
            'rentals_partial_shipment' => $this->commercialDrilldown(CommercialDocumentType::Rental, 'Parcialmente enviadas', 'commercial.rentals.index', 'status = "partially_shipped"'),
            'rentals_partial_return' => $this->commercialDrilldown(CommercialDocumentType::Rental, 'Parcialmente retornadas', 'commercial.rentals.index', 'status = "partially_returned"'),
            'open_shipments' => $this->movementDrilldown(Shipment::class, EntityType::Shipment, 'Envios abertos', 'operation.shipments.index', ['cancelled', 'completed', 'delivered']),
            'open_returns' => $this->movementDrilldown(ReturnEntry::class, EntityType::StockReturn, 'Retornos abertos', 'operation.rental-returns.index'),
            'pending_inspections' => $this->inspectionDrilldown(),
            'open_quotations' => $this->commercialDrilldown(
                CommercialDocumentType::Quotation,
                'Orçamentos abertos',
                'commercial.quotations.index',
                $this->openCommercialPipelineStatusesTql(),
            ),
            'quotations_stale' => $this->quotationsStaleDrilldown(),
            'open_proposals' => $this->commercialDrilldown(
                CommercialDocumentType::Proposal,
                'Propostas abertas',
                'commercial.proposals.index',
                $this->openCommercialPipelineStatusesTql(),
            ),
            'open_negotiations' => $this->commercialDrilldown(
                CommercialDocumentType::Negotiation,
                'Negociações em aberto',
                'commercial.negotiations.index',
                $this->openCommercialPipelineStatusesTql(),
            ),
            'sales_today' => $this->salesDrilldown('today'),
            'sales_month' => $this->salesDrilldown('month'),
            'sales_top_products', 'top_selling_products' => $this->salesTopProductsDrilldown(),
            'sales_pending' => $this->commercialDrilldown(CommercialDocumentType::Sale, 'Vendas pendentes de aprovação', 'operation.sales.index', 'status = "pending"'),
            'sale_returns' => $this->commercialDrilldown(
                CommercialDocumentType::SaleReturn,
                'Devoluções em aberto',
                'operation.returns.index',
                'status NOT IN ("cancelled", "completed")',
            ),
            'purchase_quotes' => $this->commercialDrilldown(CommercialDocumentType::PurchaseQuote, 'Cotações abertas', 'operation.purchase-quotes.index', 'status IN ("draft", "pending")'),
            'purchase_orders' => $this->commercialDrilldown(CommercialDocumentType::PurchaseOrder, 'Pedidos em aberto', 'operation.purchases.index', 'status IN ("draft", "pending")'),
            'fiscal_pending' => $this->fiscalDrilldown(),
            'billing_pending', 'billing_due_month' => $this->billingDrilldown($scope),
            'tickets_open' => $this->ticketsDrilldown('open'),
            'tickets_sla_risk' => $this->ticketsDrilldown('sla_risk'),
            'tickets_resolved' => $this->ticketsDrilldown('resolved'),
            'stock_zero' => $this->stockDrilldown('zero'),
            'stock_reserved' => $this->stockDrilldown('reserved'),
            'stock_movements_week' => $this->stockMovementsDrilldown(),
            'partners_count' => $this->partnersDrilldown(),
            'products_count' => $this->productsDrilldown(),
            'assets_available', 'assets_in_use', 'assets_reserved', 'assets_maintenance' => $this->assetFleetDrilldown($scope),
            'os_overdue', 'os_today', 'os_tomorrow', 'os_future', 'os_no_due' => $this->serviceOrderDeadlineDrilldown($scope),
            'os_open', 'os_open_today', 'os_open_overdue', 'os_open_no_due' => $this->serviceOrderOpenDrilldown($scope),
            'field_visits_today', 'field_visits_overdue', 'field_visits_tomorrow', 'field_visits_active', 'field_visits_impeded', 'field_sla_risk', 'field_visits_completed_today' => $this->fieldVisitDrilldown($scope),
            default => str_starts_with($scope, 'os_priority_')
                ? $this->serviceOrderPriorityDrilldown(substr($scope, strlen('os_priority_')))
                : throw new InvalidArgumentException("Escopo de drill-down desconhecido: {$scope}"),
        };
    }

    /**
     * @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array}
     */
    private function financialDrilldown(FinancialTitleType $type, string $scope, string $listRoute): array
    {
        $card = match ($scope) {
            'receivable_overdue', 'payable_overdue' => 'overdue',
            'receivable_due_today', 'payable_due_today' => 'due_today',
            'receivable_upcoming', 'payable_upcoming' => 'upcoming',
            'receivable_received', 'payable_received' => 'received',
            default => null,
        };

        $title = match ($card) {
            'overdue' => $type === FinancialTitleType::Receivable ? 'Contas a receber — vencidos' : 'Contas a pagar — vencidos',
            'due_today' => $type === FinancialTitleType::Receivable ? 'Contas a receber — hoje' : 'Contas a pagar — hoje',
            'upcoming' => $type === FinancialTitleType::Receivable ? 'Contas a receber — a vencer' : 'Contas a pagar — a vencer',
            'received' => $type === FinancialTitleType::Receivable ? 'Contas recebidas' : 'Contas pagas',
            default => 'Títulos financeiros',
        };

        $query = FinancialTitle::query()
            ->where('type', $type)
            ->with('partner:id,name')
            ->latest('due_date');

        if (in_array($card, ['overdue', 'due_today', 'upcoming'], true)) {
            $today = now()->toDateString();
            $query->whereIn('status', $this->openFinancialStatusKeys());
            match ($card) {
                'overdue' => $query->whereDate('due_date', '<', $today),
                'due_today' => $query->whereDate('due_date', $today),
                'upcoming' => $query->whereDate('due_date', '>', $today),
                default => null,
            };
        } else {
            $this->summaryService->applyCardFilter($query, $card);
        }

        $rows = $query->limit(20)->get()->map(fn (FinancialTitle $title) => [
            'description' => $title->description ?: '—',
            'partner' => $title->partner?->name ?? '—',
            'due_date' => $title->due_date?->format('d/m/Y') ?? '—',
            'amount' => (float) $title->amount,
            'status' => $this->catalogStatusLabel(EntityType::FinancialTitle, $title->status),
        ])->all();

        return [
            'scope' => $scope,
            'title' => $title,
            'columns' => [
                ['key' => 'description', 'label' => 'Descrição'],
                ['key' => 'partner', 'label' => 'Parceiro'],
                ['key' => 'due_date', 'label' => 'Vencimento'],
                ['key' => 'amount', 'label' => 'Valor', 'format' => 'money'],
                ['key' => 'status', 'label' => 'Situação'],
            ],
            'rows' => $rows,
            'listRoute' => $listRoute,
            'listParams' => ['summary_card' => $card],
        ];
    }

    /**
     * @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array}
     */
    private function financialUpcomingWithinDaysDrilldown(
        FinancialTitleType $type,
        string $scope,
        string $listRoute,
        int $days = 7,
    ): array {
        $from = now()->addDay()->toDateString();
        $to = now()->addDays($days)->toDateString();
        $title = $type === FinancialTitleType::Receivable
            ? "Contas a receber — próximos {$days} dias"
            : "Contas a pagar — próximos {$days} dias";

        $query = FinancialTitle::query()
            ->where('type', $type)
            ->whereIn('status', $this->openFinancialStatusKeys())
            ->whereDate('due_date', '>=', $from)
            ->whereDate('due_date', '<=', $to)
            ->with('partner:id,name')
            ->latest('due_date');

        $rows = $query->limit(20)->get()->map(fn (FinancialTitle $title) => [
            'description' => $title->description ?: '—',
            'partner' => $title->partner?->name ?? '—',
            'due_date' => $title->due_date?->format('d/m/Y') ?? '—',
            'amount' => (float) $title->amount,
            'status' => $this->catalogStatusLabel(EntityType::FinancialTitle, $title->status),
        ])->all();

        return [
            'scope' => $scope,
            'title' => $title,
            'columns' => [
                ['key' => 'description', 'label' => 'Descrição'],
                ['key' => 'partner', 'label' => 'Parceiro'],
                ['key' => 'due_date', 'label' => 'Vencimento'],
                ['key' => 'amount', 'label' => 'Valor', 'format' => 'money'],
                ['key' => 'status', 'label' => 'Situação'],
            ],
            'rows' => $rows,
            'listRoute' => $listRoute,
            'listParams' => [
                'period' => 'custom',
                'period_start' => $from,
                'period_end' => $to,
            ],
        ];
    }

    /**
     * @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array}
     */
    private function commercialDrilldown(
        CommercialDocumentType $type,
        string $title,
        string $listRoute,
        ?string $tql = null,
    ): array {
        $partyRoles = match ($type) {
            CommercialDocumentType::PurchaseOrder, CommercialDocumentType::PurchaseQuote => ['supplier'],
            default => ['customer', 'client'],
        };

        $query = ActivationOperationalScope::commercialDocuments()
            ->where('type', $type)
            ->with(['parties' => fn ($q) => $q->whereIn('role', $partyRoles)->with('partner:id,name')])
            ->latest('created_at');

        if ($tql) {
            $this->tql->applySafely($query, $tql, CommercialDocumentTqlFields::definitions());

            if (! str_contains($tql, 'status')) {
                $query->whereNotIn('status', ['cancelled', 'completed']);
            }
        } else {
            $query->whereNotIn('status', ['cancelled', 'completed']);
        }

        $rows = $query->limit(20)->get()->map(fn (CommercialDocument $doc) => [
            'number' => $doc->number ?? '—',
            'partner' => $doc->parties->first()?->partner?->name ?? '—',
            'status' => $this->commercialStatusLabel($type, (string) $doc->status),
            'total' => (float) $doc->total,
            'issue_date' => $doc->issue_date?->format('d/m/Y') ?? '—',
        ])->all();

        return [
            'scope' => $type->value,
            'title' => $title,
            'columns' => [
                ['key' => 'number', 'label' => 'Número'],
                ['key' => 'partner', 'label' => 'Parceiro'],
                ['key' => 'status', 'label' => 'Situação'],
                ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
                ['key' => 'issue_date', 'label' => 'Emissão'],
            ],
            'rows' => $rows,
            'listRoute' => $listRoute,
            'listParams' => array_filter(['tql' => $tql ?? '']),
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function rentalsExpiringDrilldown(): array
    {
        $rows = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->with(['parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name')])
            ->orderBy('end_date')
            ->limit(20)
            ->get()
            ->map(fn (CommercialDocument $doc) => [
                'number' => $doc->number ?? '—',
                'partner' => $doc->parties->first()?->partner?->name ?? '—',
                'end_date' => $doc->end_date?->format('d/m/Y') ?? '—',
                'total' => (float) $doc->total,
            ])->all();

        return [
            'scope' => 'rentals_expiring',
            'title' => 'Locações vencendo em 7 dias',
            'columns' => [
                ['key' => 'number', 'label' => 'Número'],
                ['key' => 'partner', 'label' => 'Cliente'],
                ['key' => 'end_date', 'label' => 'Término'],
                ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
            ],
            'rows' => $rows,
            'listRoute' => 'commercial.rentals.index',
            'listParams' => [
                'tql' => 'status = "active" AND end_date >= "'.now()->toDateString().'" AND end_date <= "'.now()->addDays(7)->toDateString().'"',
            ],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function rentalsOverdueDrilldown(): array
    {
        $today = now()->toDateString();
        $rows = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', $today)
            ->with(['parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name')])
            ->orderBy('end_date')
            ->limit(20)
            ->get()
            ->map(fn (CommercialDocument $doc) => [
                'number' => $doc->number ?? '—',
                'partner' => $doc->parties->first()?->partner?->name ?? '—',
                'end_date' => $doc->end_date?->format('d/m/Y') ?? '—',
                'total' => (float) $doc->total,
            ])->all();

        return [
            'scope' => 'rentals_overdue',
            'title' => 'Locações com fim vencido',
            'columns' => [
                ['key' => 'number', 'label' => 'Número'],
                ['key' => 'partner', 'label' => 'Cliente'],
                ['key' => 'end_date', 'label' => 'Término'],
                ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
            ],
            'rows' => $rows,
            'listRoute' => 'commercial.rentals.index',
            'listParams' => [
                'tql' => 'status = "active" AND end_date < "'.$today.'"',
            ],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function rentalsCreatedDrilldown(?string $period): array
    {
        [$start, $end] = $this->periodBounds($period);
        $next = Carbon::parse($end)->addDay()->toDateString();

        return $this->commercialDrilldown(
            CommercialDocumentType::Rental,
            'Novas locações',
            'commercial.rentals.index',
            'status != "cancelled" AND created_at >= "'.$start.'" AND created_at < "'.$next.'"',
        );
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function rentalsEndingTodayDrilldown(): array
    {
        $today = now()->toDateString();

        return $this->commercialDrilldown(
            CommercialDocumentType::Rental,
            'Contratos que vencem hoje',
            'commercial.rentals.index',
            'status = "active" AND end_date = "'.$today.'"',
        );
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function receivableIssuedDrilldown(?string $period): array
    {
        [$start, $end] = $this->periodBounds($period);
        $cancelled = $this->titleStatus->cancelledStatusKey();
        $tql = 'status != "'.$cancelled.'" AND issue_date >= "'.$start.'" AND issue_date <= "'.$end.'"';

        $rows = FinancialTitle::query()
            ->where('type', FinancialTitleType::Receivable)
            ->where('status', '!=', $cancelled)
            ->whereDate('issue_date', '>=', $start)
            ->whereDate('issue_date', '<=', $end)
            ->with('partner:id,name')
            ->latest('issue_date')
            ->limit(20)
            ->get()
            ->map(fn (FinancialTitle $title) => [
                'description' => $title->description ?: '—',
                'partner' => $title->partner?->name ?? '—',
                'due_date' => $title->due_date?->format('d/m/Y') ?? '—',
                'amount' => (float) $title->amount,
                'status' => $this->catalogStatusLabel(EntityType::FinancialTitle, $title->status),
            ])->all();

        return [
            'scope' => 'receivable_issued',
            'title' => 'Faturamento do período',
            'columns' => [
                ['key' => 'description', 'label' => 'Descrição'],
                ['key' => 'partner', 'label' => 'Parceiro'],
                ['key' => 'due_date', 'label' => 'Vencimento'],
                ['key' => 'amount', 'label' => 'Valor', 'format' => 'money'],
                ['key' => 'status', 'label' => 'Situação'],
            ],
            'rows' => $rows,
            'listRoute' => 'financial.titles.receivable',
            'listParams' => ['tql' => $tql],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function quotationsStaleDrilldown(): array
    {
        $cutoff = now()->subDays(7)->toDateString();

        return $this->commercialDrilldown(
            CommercialDocumentType::Quotation,
            'Orçamentos sem retorno',
            'commercial.quotations.index',
            $this->openCommercialPipelineStatusesTql().' AND created_at <= "'.$cutoff.'"',
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function periodBounds(?string $period): array
    {
        $end = now()->toDateString();
        $start = match ($period) {
            '7d' => now()->subDays(6)->toDateString(),
            '12m' => now()->subMonths(11)->startOfMonth()->toDateString(),
            default => now()->subDays(29)->toDateString(),
        };

        return [$start, $end];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    /**
     * @param  class-string<Shipment|ReturnEntry>  $modelClass
     */
    private function movementDrilldown(string $modelClass, EntityType $entityType, string $title, string $listRoute, array $excludedStatuses = ['cancelled', 'completed']): array
    {
        $rows = $modelClass::query()
            ->whereNotIn('status', $excludedStatuses)
            ->with('originDocument:id,number')
            ->latest('scheduled_date')
            ->limit(20)
            ->get()
            ->map(fn (Shipment|ReturnEntry $movement) => [
                'document' => $movement->originDocument?->number ?? '—',
                'status' => $this->catalogStatusLabel(
                    $entityType,
                    (string) $movement->status,
                ),
                'scheduled_date' => $movement->scheduled_date?->format('d/m/Y') ?? '—',
            ])->all();

        return [
            'scope' => $entityType->value,
            'title' => $title,
            'columns' => [
                ['key' => 'document', 'label' => 'Documento'],
                ['key' => 'status', 'label' => 'Situação'],
                ['key' => 'scheduled_date', 'label' => 'Agendado'],
            ],
            'rows' => $rows,
            'listRoute' => $listRoute,
            'listParams' => ['tql' => 'status NOT IN ("'.implode('", "', $excludedStatuses).'")'],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function inspectionDrilldown(): array
    {
        $rows = Inspection::query()
            ->where('status', 'pending')
            ->latest('created_at')
            ->limit(20)
            ->get()
            ->map(fn (Inspection $inspection) => [
                'reference' => $inspection->number ?: '—',
                'status' => $this->catalogStatusLabel(EntityType::Inspection, (string) $inspection->status),
                'scheduled_date' => $inspection->inspected_at?->format('d/m/Y') ?? '—',
            ])->all();

        return [
            'scope' => 'pending_inspections',
            'title' => 'Vistorias pendentes',
            'columns' => [
                ['key' => 'reference', 'label' => 'Referência'],
                ['key' => 'status', 'label' => 'Situação'],
                ['key' => 'scheduled_date', 'label' => 'Agendamento'],
            ],
            'rows' => $rows,
            'listRoute' => 'operation.inspections.index',
            'listParams' => ['tql' => 'status = "pending"'],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function salesDrilldown(string $period): array
    {
        $query = ActivationOperationalScope::commercialDocuments()
            ->where('type', CommercialDocumentType::Sale)
            ->whereNotIn('status', ['cancelled'])
            ->with(['parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name')])
            ->latest('issue_date');

        if ($period === 'today') {
            $query->whereDate('issue_date', now()->toDateString());
            $title = 'Vendas hoje';
            $tql = 'issue_date = "'.now()->toDateString().'"';
        } else {
            $query->whereDate('issue_date', '>=', now()->startOfMonth()->toDateString());
            $title = 'Vendas no mês';
            $tql = 'issue_date >= "'.now()->startOfMonth()->toDateString().'"';
        }

        $rows = $query->limit(20)->get()->map(fn (CommercialDocument $doc) => [
            'number' => $doc->number ?? '—',
            'partner' => $doc->parties->first()?->partner?->name ?? '—',
            'total' => (float) $doc->total,
            'issue_date' => $doc->issue_date?->format('d/m/Y') ?? '—',
        ])->all();

        return [
            'scope' => $period === 'today' ? 'sales_today' : 'sales_month',
            'title' => $title,
            'columns' => [
                ['key' => 'number', 'label' => 'Número'],
                ['key' => 'partner', 'label' => 'Cliente'],
                ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
                ['key' => 'issue_date', 'label' => 'Emissão'],
            ],
            'rows' => $rows,
            'listRoute' => 'operation.sales.index',
            'listParams' => ['tql' => $tql],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function fiscalDrilldown(): array
    {
        $rows = ActivationOperationalScope::fiscalDocuments()
            ->whereIn('type', [
                FiscalDocumentType::Nfe->value,
                FiscalDocumentType::Nfse->value,
                FiscalDocumentType::Nfce->value,
            ])
            ->whereIn('status', ['draft', 'pending', 'processing'])
            ->latest('created_at')
            ->limit(20)
            ->get()
            ->map(fn (FiscalDocument $doc) => [
                'number' => $doc->number ?? '—',
                'type' => $doc->type instanceof FiscalDocumentType
                    ? $doc->type->label()
                    : (FiscalDocumentType::tryFrom((string) $doc->type)?->label() ?? (string) $doc->type),
                'status' => $this->catalogStatusLabel(EntityType::FiscalDocument, (string) $doc->status),
                'total' => (float) ($doc->total ?? 0),
            ])->all();

        return [
            'scope' => 'fiscal_pending',
            'title' => 'NF pendentes de emissão',
            'columns' => [
                ['key' => 'number', 'label' => 'Número'],
                ['key' => 'type', 'label' => 'Tipo'],
                ['key' => 'status', 'label' => 'Situação'],
                ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
            ],
            'rows' => $rows,
            'listRoute' => 'fiscal.documents.index',
            'listParams' => ['tql' => 'type IN ("nfe", "nfse", "nfce") AND status IN ("draft", "pending", "processing")'],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function billingDrilldown(string $scope): array
    {
        $query = BillingCycle::query()->latest('due_date');

        if ($scope === 'billing_due_month') {
            BillingCycleBillability::scopePendingBillable($query)
                ->whereBetween('due_date', [now()->startOfMonth(), now()->endOfMonth()]);
            $title = 'Ciclos vencendo no mês';
            $listParams = ['summary_card' => 'due_month'];
        } else {
            BillingCycleBillability::scopePendingBillable($query);
            $title = 'Ciclos a faturar';
            $listParams = ['summary_card' => 'pending'];
        }

        $rows = $query->with('document:id,number')->limit(20)->get()->map(fn (BillingCycle $cycle) => [
            'reference' => $cycle->document?->number
                ? "{$cycle->document->number} · ciclo {$cycle->cycle_number}"
                : "Ciclo {$cycle->cycle_number}",
            'due_date' => $cycle->due_date?->format('d/m/Y') ?? '—',
            'amount' => (float) ($cycle->amount ?? 0),
            'status' => $this->catalogStatusLabel(EntityType::BillingCycle, (string) $cycle->status),
        ])->all();

        return [
            'scope' => $scope,
            'title' => $title,
            'columns' => [
                ['key' => 'reference', 'label' => 'Referência'],
                ['key' => 'due_date', 'label' => 'Vencimento'],
                ['key' => 'amount', 'label' => 'Valor', 'format' => 'money'],
                ['key' => 'status', 'label' => 'Situação'],
            ],
            'rows' => $rows,
            'listRoute' => 'fiscal.billing.index',
            'listParams' => $listParams,
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function ticketsDrilldown(string $mode): array
    {
        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->with([
                'parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name'),
                'ticketDetails',
                'branch.attendanceWindows',
                'branch.holidays',
            ])
            ->latest('created_at');

        $listParams = [];

        if ($mode === 'open') {
            $query->whereIn('status', [TicketStatus::Open->value, TicketStatus::InProgress->value]);
            $title = 'Chamados abertos';
            $listParams = ['tql' => 'status IN ("open", "in_progress")'];
        } elseif ($mode === 'resolved') {
            $query->where('status', TicketStatus::Resolved->value);
            $title = 'Chamados aguardando encerramento';
            $listParams = ['tql' => 'status = "resolved"'];
        } else {
            $ticketIds = app(TicketDashboard::class)->slaTicketIds()['breached'];
            $query->whereIn('id', $ticketIds);
            $title = 'Chamados com SLA violado';
            $listParams = ['sla_card' => 'breached'];
        }

        $rows = $query->limit(20)->get()->map(function (CommercialDocument $ticket) use ($mode) {
            $details = $ticket->ticketDetails;
            $branch = $ticket->branch;
            $slaState = null;
            $overdueMinutes = null;
            $minutesUntilBreach = null;

            if ($details && $branch) {
                $slaState = $this->sla->aggregateState($ticket, $details, $branch);
                $overdueMinutes = $this->sla->overdueMinutes($ticket, $details, $branch);
                $minutesUntilBreach = $this->sla->minutesUntilBreach($ticket, $details, $branch);
            }

            $row = [
                'number' => $ticket->number ?? '—',
                'partner' => $ticket->parties->first()?->partner?->name ?? '—',
                'status' => $this->commercialStatusLabel(CommercialDocumentType::Ticket, (string) $ticket->status),
                'priority' => $details?->priority?->label() ?? '—',
            ];

            if ($mode === 'sla_risk') {
                $row['sla_state'] = $slaState ?? '—';
                $row['overdue_minutes'] = $overdueMinutes;
                $row['minutes_until_breach'] = $minutesUntilBreach;
            }

            return $row;
        })->all();

        $result = [
            'scope' => "tickets_{$mode}",
            'title' => $title,
            'columns' => [
                ['key' => 'number', 'label' => 'Número'],
                ['key' => 'partner', 'label' => 'Cliente'],
                ['key' => 'priority', 'label' => 'Prioridade'],
                ['key' => 'status', 'label' => 'Situação'],
            ],
            'rows' => $rows,
            'listRoute' => 'operation.tickets.index',
            'listParams' => $listParams,
        ];

        if ($mode === 'sla_risk') {
            $overdueValues = collect($rows)->pluck('overdue_minutes')->filter(fn ($value) => $value !== null);
            $untilBreachValues = collect($rows)->pluck('minutes_until_breach')->filter(fn ($value) => $value !== null);

            $result['columns'][] = ['key' => 'sla_state', 'label' => 'SLA'];
            $result['columns'][] = ['key' => 'overdue_minutes', 'label' => 'Atraso (min)'];
            $result['columns'][] = ['key' => 'minutes_until_breach', 'label' => 'Restante (min)'];
            $result['summary'] = [
                'count' => count($rows),
                'avg_overdue_minutes' => $overdueValues->isNotEmpty()
                    ? (int) round($overdueValues->avg())
                    : null,
                'avg_minutes_until_breach' => $untilBreachValues->isNotEmpty()
                    ? (int) round($untilBreachValues->avg())
                    : null,
                'breached_count' => collect($rows)->where('sla_state', 'breached')->count(),
            ];
        }

        return $result;
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function stockDrilldown(string $mode): array
    {
        $query = StockBalance::query()->forSaleQuantity()->with(['product:id,name,sku', 'warehouse:id,name']);

        if ($mode === 'zero') {
            $query->where('quantity', '<=', 0);
            $title = 'Saldo zerado ou negativo';
            $listTql = 'quantity <= 0';
        } else {
            $query->where('reserved_quantity', '>', 0);
            $title = 'Itens com reserva';
            $listTql = 'reserved_quantity > 0';
        }

        $rows = $query->limit(20)->get()->map(fn (StockBalance $balance) => [
            'product' => $balance->product?->name ?? '—',
            'sku' => $balance->product?->sku ?? '—',
            'warehouse' => $balance->warehouse?->name ?? '—',
            'quantity' => (float) $balance->quantity,
        ])->all();

        return [
            'scope' => "stock_{$mode}",
            'title' => $title,
            'columns' => [
                ['key' => 'product', 'label' => 'Produto'],
                ['key' => 'sku', 'label' => 'SKU'],
                ['key' => 'warehouse', 'label' => 'Depósito'],
                ['key' => 'quantity', 'label' => 'Saldo'],
            ],
            'rows' => $rows,
            'listRoute' => 'stock.index',
            'listParams' => ['tql' => $listTql],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function stockMovementsDrilldown(): array
    {
        $rows = StockMovement::query()
            ->where('created_at', '>=', now()->subDays(7))
            ->with(['product:id,name', 'warehouse:id,name'])
            ->latest('created_at')
            ->limit(20)
            ->get()
            ->map(fn (StockMovement $movement) => [
                'product' => $movement->product?->name ?? '—',
                'warehouse' => $movement->warehouse?->name ?? '—',
                'quantity' => (float) $movement->quantity,
                'type' => $movement->type instanceof StockMovementType
                    ? $movement->type->label()
                    : (StockMovementType::tryFrom((string) $movement->type)?->label() ?? (string) $movement->type),
            ])->all();

        return [
            'scope' => 'stock_movements_week',
            'title' => 'Movimentações recentes',
            'columns' => [
                ['key' => 'product', 'label' => 'Produto'],
                ['key' => 'warehouse', 'label' => 'Depósito'],
                ['key' => 'quantity', 'label' => 'Qtd.'],
                ['key' => 'type', 'label' => 'Tipo'],
            ],
            'rows' => $rows,
            'listRoute' => 'stock.movements.index',
            'listParams' => ['tql' => 'created_at >= last7days()'],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function partnersDrilldown(): array
    {
        $rows = Partner::query()
            ->whereNull('merged_into_id')
            ->latest('created_at')
            ->limit(20)
            ->get(['name', 'email', 'created_at'])
            ->map(fn (Partner $partner) => [
                'name' => $partner->name,
                'email' => $partner->email ?? '—',
                'created_at' => $partner->created_at?->format('d/m/Y') ?? '—',
            ])->all();

        return [
            'scope' => 'partners_count',
            'title' => 'Parceiros recentes',
            'columns' => [
                ['key' => 'name', 'label' => 'Nome'],
                ['key' => 'email', 'label' => 'E-mail'],
                ['key' => 'created_at', 'label' => 'Cadastro'],
            ],
            'rows' => $rows,
            'listRoute' => 'partners.index',
            'listParams' => [],
        ];
    }

    /**
     * @return array{scope: string, title: string, columns: array, rows: array, total: int, listRoute: string, listParams: array}
     */
    private function assetFleetDrilldown(string $scope): array
    {
        $definition = match ($scope) {
            'assets_available' => [
                'title' => 'Equipamentos disponíveis',
                'statuses' => [AssetStatus::Available->value],
            ],
            'assets_reserved' => [
                'title' => 'Equipamentos reservados',
                'statuses' => [AssetStatus::Reserved->value],
            ],
            'assets_maintenance' => [
                'title' => 'Equipamentos em manutenção',
                'statuses' => [AssetStatus::Maintenance->value],
            ],
            'assets_in_use' => [
                'title' => 'Equipamentos em uso',
                'statuses' => [AssetStatus::Allocated->value, AssetStatus::WithClient->value],
            ],
            default => throw new InvalidArgumentException("Escopo de frota desconhecido: {$scope}"),
        };

        $query = Asset::query()
            ->whereIn('status', $definition['statuses'])
            ->with('product:id,name');

        $total = (clone $query)->count();
        $rows = (clone $query)
            ->orderBy('asset_tag')
            ->orderBy('serial_number')
            ->limit(100)
            ->get()
            ->map(fn (Asset $asset) => [
                'asset_tag' => $asset->asset_tag ?: ($asset->serial_number ?: '—'),
                'product' => $asset->product?->name ?? '—',
                'serial_number' => $asset->serial_number ?: '—',
                'status' => AssetStatus::labelFor($asset->status instanceof AssetStatus ? $asset->status->value : (string) $asset->status),
            ])->all();

        return [
            'scope' => $scope,
            'title' => $definition['title'],
            'columns' => [
                ['key' => 'asset_tag', 'label' => 'Patrimônio'],
                ['key' => 'product', 'label' => 'Produto'],
                ['key' => 'serial_number', 'label' => 'Nº série'],
                ['key' => 'status', 'label' => 'Situação'],
            ],
            'rows' => $rows,
            'total' => $total,
            'listRoute' => '',
            'listParams' => [],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function productsDrilldown(): array
    {
        $rows = Product::query()
            ->catalogProducts()
            ->latest('created_at')
            ->limit(20)
            ->get(['name', 'sku', 'created_at'])
            ->map(fn (Product $product) => [
                'name' => $product->name,
                'sku' => $product->sku ?? '—',
                'created_at' => $product->created_at?->format('d/m/Y') ?? '—',
            ])->all();

        return [
            'scope' => 'products_count',
            'title' => 'Produtos recentes',
            'columns' => [
                ['key' => 'name', 'label' => 'Nome'],
                ['key' => 'sku', 'label' => 'SKU'],
                ['key' => 'created_at', 'label' => 'Cadastro'],
            ],
            'rows' => $rows,
            'listRoute' => 'products.index',
            'listParams' => [],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function salesTopProductsDrilldown(): array
    {
        $items = $this->productCharts->topByDocumentTypes([CommercialDocumentType::Sale], 30, 20);

        $rows = collect($items)->values()->map(fn (array $item, int $index) => [
            'rank' => $index + 1,
            'product' => $item['name'],
            'total' => $item['total'],
            'quantity' => $item['quantity'],
        ])->all();

        return [
            'scope' => 'sales_top_products',
            'title' => 'Top produtos vendidos (30 dias)',
            'columns' => [
                ['key' => 'rank', 'label' => '#'],
                ['key' => 'product', 'label' => 'Produto'],
                ['key' => 'total', 'label' => 'Faturamento', 'format' => 'money'],
                ['key' => 'quantity', 'label' => 'Quantidade'],
            ],
            'rows' => $rows,
            'listRoute' => 'operation.sales.index',
            'listParams' => [],
            'summary' => [
                'top_product' => $items[0] ?? null,
            ],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function serviceOrderOpenDrilldown(string $scope): array
    {
        $today = now()->toDateString();
        $open = 'status IN ("open", "in_progress", "waiting_parts")';

        [$title, $tql] = match ($scope) {
            'os_open_today' => ['O.S. que vencem hoje', $open.' AND due_at = "'.$today.'"'],
            'os_open_overdue' => ['O.S. atrasadas', $open.' AND due_at < "'.$today.'"'],
            'os_open_no_due' => ['O.S. sem prazo', $open.' AND due_at IS NULL'],
            default => ['O.S. abertas', $open],
        };

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereIn('status', ['open', 'in_progress', 'waiting_parts'])
            ->with(['parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name')])
            ->latest('due_at');

        match ($scope) {
            'os_open_today' => $query->whereDate('due_at', $today),
            'os_open_overdue' => $query->whereNotNull('due_at')->whereDate('due_at', '<', $today),
            'os_open_no_due' => $query->whereNull('due_at'),
            default => null,
        };

        $rows = $query->limit(20)->get()->map(fn (CommercialDocument $order) => [
            'number' => $order->number ?? '—',
            'partner' => $order->parties->first()?->partner?->name ?? '—',
            'due_at' => $order->due_at?->format('d/m/Y') ?? '—',
            'priority' => ServiceOrderPriority::tryFrom((string) $order->priority)?->label() ?? '—',
            'total' => (float) $order->total,
        ])->all();

        return [
            'scope' => $scope,
            'title' => $title,
            'columns' => [
                ['key' => 'number', 'label' => 'Número'],
                ['key' => 'partner', 'label' => 'Cliente'],
                ['key' => 'due_at', 'label' => 'Prazo'],
                ['key' => 'priority', 'label' => 'Prioridade'],
                ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
            ],
            'rows' => $rows,
            'listRoute' => 'operation.service-orders.index',
            'listParams' => ['tql' => $tql],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function serviceOrderDeadlineDrilldown(string $scope): array
    {
        [$title, $tql] = match ($scope) {
            'os_overdue' => ['O.S. vencidas', 'due_at < "'.now()->toDateString().'" AND status != "cancelled"'],
            'os_today' => ['O.S. para hoje', 'due_at = "'.now()->toDateString().'"'],
            'os_tomorrow' => ['O.S. para amanhã', 'due_at = "'.now()->addDay()->toDateString().'"'],
            'os_future' => ['O.S. futuras', 'due_at > "'.now()->addDay()->toDateString().'"'],
            'os_no_due' => ['O.S. sem prazo', 'due_at IS NULL'],
            default => ['Ordens de serviço', ''],
        };

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereNotIn('status', ['cancelled'])
            ->with(['parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name')])
            ->latest('due_at');

        $today = Carbon::today();
        $tomorrow = Carbon::tomorrow();

        match ($scope) {
            'os_overdue' => $query->whereDate('due_at', '<', $today),
            'os_today' => $query->whereDate('due_at', $today),
            'os_tomorrow' => $query->whereDate('due_at', $tomorrow),
            'os_future' => $query->whereDate('due_at', '>', $tomorrow),
            'os_no_due' => $query->whereNull('due_at'),
            default => null,
        };

        $rows = $query->limit(20)->get()->map(fn (CommercialDocument $order) => [
            'number' => $order->number ?? '—',
            'partner' => $order->parties->first()?->partner?->name ?? '—',
            'due_at' => $order->due_at?->format('d/m/Y') ?? '—',
            'priority' => ServiceOrderPriority::tryFrom((string) $order->priority)?->label() ?? '—',
            'total' => (float) $order->total,
        ])->all();

        return [
            'scope' => $scope,
            'title' => $title,
            'columns' => [
                ['key' => 'number', 'label' => 'Número'],
                ['key' => 'partner', 'label' => 'Cliente'],
                ['key' => 'due_at', 'label' => 'Prazo'],
                ['key' => 'priority', 'label' => 'Prioridade'],
                ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
            ],
            'rows' => $rows,
            'listRoute' => 'operation.service-orders.index',
            'listParams' => ['tql' => $tql],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function serviceOrderPriorityDrilldown(string $priority): array
    {
        $label = ServiceOrderPriority::tryFrom($priority)?->label() ?? $priority;

        $rows = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('priority', $priority)
            ->whereNotIn('status', ['cancelled'])
            ->with(['parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name')])
            ->latest('due_at')
            ->limit(20)
            ->get()
            ->map(fn (CommercialDocument $order) => [
                'number' => $order->number ?? '—',
                'partner' => $order->parties->first()?->partner?->name ?? '—',
                'due_at' => $order->due_at?->format('d/m/Y') ?? '—',
                'status' => $this->commercialStatusLabel(CommercialDocumentType::ServiceOrder, (string) $order->status),
                'total' => (float) $order->total,
            ])->all();

        return [
            'scope' => "os_priority_{$priority}",
            'title' => "O.S. — prioridade {$label}",
            'columns' => [
                ['key' => 'number', 'label' => 'Número'],
                ['key' => 'partner', 'label' => 'Cliente'],
                ['key' => 'due_at', 'label' => 'Prazo'],
                ['key' => 'status', 'label' => 'Situação'],
                ['key' => 'total', 'label' => 'Total', 'format' => 'money'],
            ],
            'rows' => $rows,
            'listRoute' => 'operation.service-orders.index',
            'listParams' => ['tql' => 'priority = "'.$priority.'"'],
        ];
    }

    /** @return array{scope: string, title: string, columns: array, rows: array, listRoute: string, listParams: array} */
    private function fieldVisitDrilldown(string $scope): array
    {
        $preset = match ($scope) {
            'field_visits_today' => 'today',
            'field_visits_overdue' => 'overdue',
            'field_visits_tomorrow' => 'tomorrow',
            'field_visits_active' => 'active',
            'field_visits_impeded' => 'impeded',
            'field_sla_risk' => 'sla_risk',
            'field_visits_completed_today' => 'completed_today',
            default => 'today',
        };

        $title = match ($scope) {
            'field_visits_today' => 'Visitas hoje',
            'field_visits_overdue' => 'Visitas atrasadas',
            'field_visits_tomorrow' => 'Visitas amanhã',
            'field_visits_active' => 'Visitas em execução',
            'field_visits_impeded' => 'Visitas impedidas',
            'field_sla_risk' => 'Visitas com SLA em risco',
            'field_visits_completed_today' => 'Visitas concluídas hoje',
            default => 'Visitas de campo',
        };

        $query = FieldVisit::query()
            ->whereNull('archived_at')
            ->with([
                'serviceOrder:id,number',
                'responsibleTechnician.partner:id,name',
                'address:id,street,city,state',
                'serviceOrder.parties' => fn ($q) => $q->whereIn('role', ['customer', 'client'])->with('partner:id,name'),
            ]);

        $this->applyFieldVisitPreset($query, $preset);

        $rows = $query->orderBy('scheduled_at')->limit(20)->get()->map(function (FieldVisit $visit) {
            $address = collect([$visit->address?->street, $visit->address?->city, $visit->address?->state])
                ->filter()
                ->implode(' — ');

            return [
                'sequence' => $visit->sequence,
                'service_order' => $visit->serviceOrder?->number ?? '—',
                'technician' => $visit->responsibleTechnician?->partner?->name ?? '—',
                'customer' => $visit->serviceOrder?->parties->first()?->partner?->name ?? '—',
                'status' => $this->catalogStatusLabel(EntityType::FieldVisit, (string) $visit->status),
                'scheduled_at' => $visit->scheduled_at?->format('d/m/Y H:i') ?? '—',
                'address' => $address !== '' ? $address : '—',
            ];
        })->all();

        return [
            'scope' => $scope,
            'title' => $title,
            'columns' => [
                ['key' => 'sequence', 'label' => 'Seq.'],
                ['key' => 'service_order', 'label' => 'O.S.'],
                ['key' => 'customer', 'label' => 'Cliente'],
                ['key' => 'technician', 'label' => 'Colaborador'],
                ['key' => 'scheduled_at', 'label' => 'Agendamento'],
                ['key' => 'status', 'label' => 'Situação'],
                ['key' => 'address', 'label' => 'Endereço'],
            ],
            'rows' => $rows,
            'listRoute' => 'field.visits.index',
            'listParams' => ['preset' => $preset],
        ];
    }

    /**
     * @param  Builder<FieldVisit>  $query
     */
    private function applyFieldVisitPreset(Builder $query, string $preset): void
    {
        $today = now()->startOfDay();
        $tomorrow = now()->copy()->addDay()->startOfDay();
        $tomorrowEnd = $tomorrow->copy()->endOfDay();

        $terminal = collect(FieldVisitStatus::cases())
            ->filter(fn (FieldVisitStatus $status) => $status->isTerminal())
            ->map(fn (FieldVisitStatus $status) => $status->value)
            ->all();

        match ($preset) {
            'today' => $query
                ->whereNotIn('status', $terminal)
                ->whereDate('scheduled_at', $today->toDateString()),
            'overdue' => $query
                ->whereNotIn('status', $terminal)
                ->whereDate('scheduled_at', '<', $today->toDateString()),
            'tomorrow' => $query
                ->whereNotIn('status', $terminal)
                ->whereBetween('scheduled_at', [$tomorrow, $tomorrowEnd]),
            'active' => $query->whereIn('status', [
                FieldVisitStatus::EnRoute->value,
                FieldVisitStatus::InProgress->value,
                FieldVisitStatus::Paused->value,
            ]),
            'impeded' => $query->where('status', FieldVisitStatus::Impeded->value),
            'sla_risk' => $this->applyFieldVisitSlaRiskScope($query),
            'completed_today' => $query
                ->where('status', FieldVisitStatus::Completed->value)
                ->where(function (Builder $q) {
                    $q->whereDate('signed_at', now()->toDateString())
                        ->orWhereHas('statusEvents', fn (Builder $inner) => $inner
                            ->where('to_status', FieldVisitStatus::Completed->value)
                            ->whereDate('created_at', now()->toDateString()));
                }),
            default => null,
        };
    }

    /**
     * @param  Builder<FieldVisit>  $query
     */
    private function applyFieldVisitSlaRiskScope(Builder $query): void
    {
        $terminal = collect(FieldVisitStatus::cases())
            ->filter(fn (FieldVisitStatus $status) => $status->isTerminal())
            ->map(fn (FieldVisitStatus $status) => $status->value)
            ->all();

        $query->whereNotIn('status', $terminal);

        if (! app(FieldModuleRegistry::class)->isEnabled('sla')) {
            $query->whereRaw('1 = 0');

            return;
        }

        $threshold = now()->addHours(4);
        $query->where(function (Builder $q) use ($threshold) {
            $q->where(function (Builder $inner) use ($threshold) {
                $inner->whereNotNull('sla_dispatch_due_at')
                    ->where('sla_dispatch_due_at', '<=', $threshold);
            })->orWhere(function (Builder $inner) use ($threshold) {
                $inner->whereNotNull('sla_on_site_due_at')
                    ->where('sla_on_site_due_at', '<=', $threshold);
            });
        });
    }

    private function catalogStatusLabel(EntityType $entityType, ?string $status): string
    {
        if ($status === null || $status === '') {
            return '—';
        }

        $fromCatalog = $this->statusService->getDefinitions($entityType)
            ->firstWhere('key', $status)?->label;

        if (is_string($fromCatalog) && $fromCatalog !== '') {
            return $fromCatalog;
        }

        if ($entityType === EntityType::FinancialTitle) {
            return $this->titleStatus->catalogForFrontend()['labels'][$status] ?? $status;
        }

        return $status;
    }

    private function commercialStatusLabel(CommercialDocumentType $type, string $status): string
    {
        if ($type === CommercialDocumentType::Rental) {
            return RentalStateMachine::statusLabel($status);
        }

        if ($type === CommercialDocumentType::Ticket) {
            $fromCatalog = $this->catalogStatusLabel(EntityType::Ticket, $status);

            return $fromCatalog !== $status ? $fromCatalog : (TicketStatus::tryFrom($status)?->label() ?? $status);
        }

        $entityType = match ($type) {
            CommercialDocumentType::Quotation => EntityType::Quotation,
            CommercialDocumentType::Sale, CommercialDocumentType::SaleReturn => EntityType::Sale,
            CommercialDocumentType::PurchaseOrder => EntityType::Purchase,
            CommercialDocumentType::PurchaseQuote => EntityType::PurchaseQuote,
            CommercialDocumentType::ServiceOrder => EntityType::ServiceOrder,
            default => EntityType::CommercialDocument,
        };

        $fromCatalog = $this->catalogStatusLabel($entityType, $status);

        if ($fromCatalog !== $status) {
            return $fromCatalog;
        }

        return CommercialDocumentStatus::tryFrom($status)?->label() ?? $status;
    }

    private function openCommercialPipelineStatusesTql(): string
    {
        return 'status IN ("draft", "open", "pending", "sent", "negotiating")';
    }
}
