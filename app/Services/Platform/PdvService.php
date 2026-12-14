<?php

namespace App\Services\Platform;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Events\Realtime\PdvSessionUpdated;
use App\Models\Branch;
use App\Models\CashFlowEntry;
use App\Models\CommercialDocument;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PdvCashMovement;
use App\Models\PdvCashSession;
use App\Models\PdvRegister;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Models\Warehouse;
use App\Services\Commercial\CommercialDocumentStatusService;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Financial\FinancialTitleService;
use App\Services\Financial\SettlementService;
use App\Services\Fiscal\FiscalBillingService;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\PdvNfceService;
use App\Services\Operation\SaleService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PdvService
{
    public function __construct(
        private readonly SaleService $saleService,
        private readonly FinancialTitleService $financialTitleService,
        private readonly SettlementService $settlementService,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly FiscalBillingService $fiscalBillingService,
        private readonly FiscalDocumentService $fiscalDocumentService,
        private readonly PdvNfceService $pdvNfceService,
        private readonly PdvSettingService $pdvSettings,
        private readonly CommercialDocumentStatusService $statusService,
    ) {}

    public function defaultConsumerPartner(): ?Partner
    {
        return $this->pdvSettings->defaultConsumerPartner();
    }

    public function openSession(PdvRegister $register, array $data): PdvCashSession
    {
        // QA2-FIN-013: as recusas da abertura voltam como erro de validação (422 no formulário), não 500.
        if (! $register->active) {
            throw ValidationException::withMessages(['pdv_register_id' => 'Este caixa PDV está inativo.']);
        }

        if (PdvCashSession::query()
            ->where('pdv_register_id', $register->id)
            ->where('status', 'open')
            ->exists()) {
            throw ValidationException::withMessages(['pdv_register_id' => 'Este caixa já está aberto.']);
        }

        $ownOpenSession = PdvCashSession::query()
            ->with('register:id,name')
            ->where('opened_by', Auth::id())
            ->where('status', 'open')
            ->first();

        if ($ownOpenSession !== null) {
            throw ValidationException::withMessages([
                'pdv_register_id' => sprintf(
                    'Você já possui um caixa aberto: %s. Feche esse caixa antes de abrir outro (um caixa aberto por operador).',
                    $ownOpenSession->register?->name ?? 'outro caixa',
                ),
            ]);
        }

        return DB::transaction(function () use ($register, $data) {
            $session = PdvCashSession::query()->create([
                'pdv_register_id' => $register->id,
                'branch_id' => $register->branch_id,
                'financial_account_id' => $register->financial_account_id,
                'opening_balance' => (float) ($data['opening_balance'] ?? 0),
                'status' => 'open',
                'opened_by' => Auth::id(),
                'opened_at' => now(),
            ]);

            $movement = $this->recordMovement($session, 'opening', (float) ($data['opening_balance'] ?? 0), [
                'post_to_financial' => (bool) ($data['post_to_financial'] ?? false),
                'notes' => $data['notes'] ?? null,
            ]);

            if ($movement?->post_to_financial) {
                $this->postCashAdjustment(
                    session: $session,
                    movement: $movement,
                    movementType: 'opening',
                    type: FinancialTitleType::Receivable,
                    amount: (float) ($data['opening_balance'] ?? 0),
                    description: 'Abertura de caixa',
                );
            }

            $this->broadcastSession($session);

            return $session->fresh();
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>|null  $payments
     */
    public function finalizeSale(PdvCashSession $session, array $items, array $data, ?array $payments = null): CommercialDocument
    {
        $this->assertSessionOpen($session);

        if (! $this->nfceConfirmationRequired($session)) {
            $sale = $this->saleService->create(
                $this->buildSalePayload($session, $items, $data, $payments, CommercialDocumentStatus::Approved->value),
            );
            $this->recordSaleMovement($session, $sale);
            $this->broadcastSession($session);

            return $sale->fresh(['items', 'parties']);
        }

        $sale = $this->upsertOpenCheckout($session, $items, $data, $payments);
        $transmit = filter_var($data['transmit'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if (! $transmit) {
            return $sale;
        }

        return $this->transmitOpenSale($sale);
    }

    /**
     * Decisão de 2026-12-14: a NFC-e do PDV é configurada por filial. Todos os caixas da filial seguem
     * `branches.nfce_emission_enabled`; filial desligada finaliza a venda sem NFC-e.
     */
    public function nfceConfirmationRequired(PdvCashSession $session): bool
    {
        if (blank($session->branch_id)) {
            return false;
        }

        return (bool) Branch::query()->whereKey($session->branch_id)->value('nfce_emission_enabled');
    }

    /**
     * A venda do caixa só sai de "em aberto" quando a NFC-e autoriza.
     * Rejeição, pendência ou falha de transmissão não alteram o status.
     */
    public function transmitOpenSale(CommercialDocument $sale): CommercialDocument
    {
        $this->assertOpenCheckout($sale);

        try {
            $fiscal = $this->emitNfce($sale);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        if ($fiscal->status !== 'authorized') {
            return $sale->fresh(['items', 'parties', 'fiscalDocuments']);
        }

        return $this->confirmAuthorizedSale($sale->fresh());
    }

    public function confirmAuthorizedSale(CommercialDocument $sale): CommercialDocument
    {
        if ($this->authorizedNfceForSale($sale) === null) {
            return $sale;
        }

        $status = (string) $sale->status;

        if ($status !== CommercialDocumentStatus::Draft->value) {
            return $sale;
        }

        $sale = $this->statusService->transition($sale, CommercialDocumentStatus::Approved->value);
        $session = PdvCashSession::query()->find($sale->pdv_session_id);

        if ($session) {
            $this->recordSaleMovement($session, $sale);
            $this->broadcastSession($session);
        }

        return $sale->fresh(['items', 'parties']);
    }

    public function nfceRejectionMessage(CommercialDocument $sale): ?string
    {
        $fiscal = $sale->fiscalDocuments()
            ->where('type', FiscalDocumentType::Nfce)
            ->latest()
            ->first();

        if ($fiscal === null || $fiscal->status === 'authorized') {
            return null;
        }

        $message = trim((string) $fiscal->status_message);

        return $message !== ''
            ? $message
            : 'NFC-e não autorizada. A venda permanece em aberto.';
    }

    /**
     * Mesmo formato do flash da NF-e rejeitada, para o modal "Analisar com IA".
     *
     * @return array<string, mixed>|null
     */
    public function nfceRejectionFeedback(CommercialDocument $sale): ?array
    {
        $fiscal = $sale->fiscalDocuments()
            ->where('type', FiscalDocumentType::Nfce)
            ->latest()
            ->first();

        if ($fiscal === null || $fiscal->status === 'authorized') {
            return null;
        }

        $code = trim((string) ($fiscal->status_code ?? ''));
        $reason = trim((string) ($fiscal->status_message ?? ''));

        if ($reason === '') {
            $reason = 'A SEFAZ rejeitou a NFC-e.';
        }

        return [
            'outcome' => 'rejected',
            'sale_id' => $sale->id,
            'fiscal_document_id' => $fiscal->id,
            'status_code' => $code !== '' ? $code : null,
            'title' => 'NFC-e rejeitada pela SEFAZ',
            'detail' => $code !== '' ? "{$code} — {$reason}" : $reason,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function nfceRejectionFeedbackForSession(PdvCashSession $session): ?array
    {
        $sale = CommercialDocument::query()
            ->where('pdv_session_id', $session->id)
            ->where('type', CommercialDocumentType::Sale)
            ->where('status', CommercialDocumentStatus::Draft->value)
            ->with('fiscalDocuments')
            ->latest()
            ->first();

        return $sale ? $this->nfceRejectionFeedback($sale) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function openCheckoutPresentation(PdvCashSession $session): ?array
    {
        if (! $this->nfceConfirmationRequired($session)) {
            return null;
        }

        $sale = CommercialDocument::query()
            ->where('pdv_session_id', $session->id)
            ->where('type', CommercialDocumentType::Sale)
            ->where('status', CommercialDocumentStatus::Draft->value)
            ->with(['items.product', 'parties', 'fiscalDocuments'])
            ->latest()
            ->get()
            ->first(fn (CommercialDocument $document) => $this->isOpenCheckout($document));

        return $sale ? $this->presentOpenCheckout($sale) : null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function holdSale(PdvCashSession $session, array $items, array $data): CommercialDocument
    {
        $this->assertSessionOpen($session);

        return $this->saleService->create(
            $this->buildSalePayload($session, $items, $data, null, CommercialDocumentStatus::Draft->value),
        );
    }

    public function cancelSale(CommercialDocument $sale): CommercialDocument
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            throw new InvalidArgumentException('Somente vendas podem ser canceladas.');
        }

        if ($sale->status === CommercialDocumentStatus::Cancelled->value) {
            throw new InvalidArgumentException('Venda já cancelada.');
        }

        if ($this->postingService->alreadyPosted($sale)) {
            throw new InvalidArgumentException('Venda com financeiro lançado não pode ser cancelada pelo PDV.');
        }

        $sale->update(['status' => CommercialDocumentStatus::Cancelled->value]);

        return $sale->fresh();
    }

    public function supply(PdvCashSession $session, array $data): PdvCashMovement
    {
        $this->assertSessionOpen($session);

        return DB::transaction(function () use ($session, $data) {
            $amount = (float) $data['amount'];
            $movement = $this->recordMovement($session, 'supply', $amount, [
                'post_to_financial' => (bool) ($data['post_to_financial'] ?? false),
                'partner_id' => $data['partner_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($movement->post_to_financial) {
                $this->postCashAdjustment(
                    session: $session,
                    movement: $movement,
                    movementType: 'supply',
                    type: FinancialTitleType::Receivable,
                    amount: $amount,
                    description: 'Reforço de caixa',
                    partnerId: $data['partner_id'] ?? null,
                );
            }

            $this->broadcastSession($session);

            return $movement->fresh();
        });
    }

    public function withdrawal(PdvCashSession $session, array $data): PdvCashMovement
    {
        $this->assertSessionOpen($session);

        return DB::transaction(function () use ($session, $data) {
            $amount = (float) $data['amount'];
            PdvCashSession::query()->whereKey($session->id)->lockForUpdate()->first();

            // QA2-FIN-009: a sangria sai do dinheiro do caixa e não pode deixá-lo negativo.
            $cashBalance = $this->calculateExpectedCashBalance($session);

            if ($amount > $cashBalance + 0.009) {
                throw ValidationException::withMessages([
                    'amount' => sprintf(
                        'A sangria não pode ser maior que o saldo em dinheiro do caixa: R$ %s.',
                        number_format(max(0, $cashBalance), 2, ',', '.'),
                    ),
                ]);
            }

            $movement = $this->recordMovement($session, 'withdrawal', $amount, [
                'post_to_financial' => (bool) ($data['post_to_financial'] ?? false),
                'partner_id' => $data['partner_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($movement->post_to_financial) {
                $this->postCashAdjustment(
                    session: $session,
                    movement: $movement,
                    movementType: 'withdrawal',
                    type: FinancialTitleType::Payable,
                    amount: $amount,
                    description: 'Sangria de caixa',
                    partnerId: $data['partner_id'] ?? null,
                );
            }

            $this->broadcastSession($session);

            return $movement->fresh();
        });
    }

    public function closeSession(PdvCashSession $session, array $data): PdvCashSession
    {
        $this->assertSessionOpen($session);

        return DB::transaction(function () use ($session, $data) {
            $expected = $this->calculateExpectedCashBalance($session);
            $counted = isset($data['counted_balance']) ? (float) $data['counted_balance'] : null;
            $variance = $counted !== null ? round($counted - $expected, 2) : null;

            if ($variance !== null && abs($variance) > 0.009) {
                $movement = $this->recordMovement($session, 'variance', abs($variance), [
                    'post_to_financial' => (bool) ($data['post_variance_to_financial'] ?? true),
                    'notes' => $variance > 0 ? 'Sobra de caixa' : 'Falta de caixa',
                ]);

                if ($movement->post_to_financial) {
                    $this->postCashAdjustment(
                        session: $session,
                        movement: $movement,
                        movementType: $variance > 0 ? 'surplus' : 'shortage',
                        type: $variance > 0 ? FinancialTitleType::Receivable : FinancialTitleType::Payable,
                        amount: abs($variance),
                        description: $variance > 0 ? 'Sobra de caixa' : 'Falta de caixa',
                    );
                }
            }

            if ((bool) ($data['post_to_financial'] ?? false) && $expected > 0) {
                $movement = $this->recordMovement($session, 'close', $expected, [
                    'post_to_financial' => true,
                    'notes' => 'Fechamento de caixa',
                ]);

                $this->postCashAdjustment(
                    session: $session,
                    movement: $movement,
                    movementType: 'close',
                    type: FinancialTitleType::Payable,
                    amount: $expected,
                    description: 'Fechamento de caixa',
                );
            }

            $session->update([
                'status' => 'closed',
                'closing_balance' => $expected,
                'expected_balance' => $expected,
                'counted_balance' => $counted,
                'variance' => $variance,
                'closed_by' => Auth::id(),
                'closed_at' => now(),
            ]);

            $this->broadcastSession($session->fresh());

            return $session->fresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function sessionSummary(PdvCashSession $session): array
    {
        $session->loadMissing(['branch', 'financialAccount', 'movements', 'sales.parties.partner']);

        $cashPaymentMethod = $this->resolveCashPaymentMethod();
        $expectedCash = $this->calculateExpectedCashBalance($session);
        $sales = $session->sales()
            ->where('type', CommercialDocumentType::Sale)
            ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
            ->with(['parties.partner', 'items'])
            ->latest()
            ->get();

        $paymentBreakdown = $this->buildPaymentBreakdown($session);

        return [
            'session' => $session,
            'expected_cash_balance' => $expectedCash,
            'sales' => $sales,
            'payment_breakdown' => $paymentBreakdown,
            'sections' => [
                'opening' => $this->sectionTotals($session, 'opening', $cashPaymentMethod),
                'sales' => $this->salesSectionTotals($session, $cashPaymentMethod),
                'returns' => $this->returnsSectionTotals($session, $cashPaymentMethod),
                'supply' => $this->sectionTotals($session, 'supply', $cashPaymentMethod),
                'withdrawal' => $this->sectionTotals($session, 'withdrawal', $cashPaymentMethod),
            ],
        ];
    }

    /**
     * @return Collection<int, Product>
     */
    public function lookupProducts(?string $query = null, int $limit = 20): Collection
    {
        $builder = Product::query()
            ->where('pdv_enabled', true)
            ->where('status', 'active')
            ->orderBy('name');

        if (filled($query)) {
            $builder->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('sku', 'like', "%{$query}%")
                    ->orWhere('gtin', 'like', "%{$query}%");
            });
        }

        return $builder->limit($limit)->get(['id', 'name', 'sku', 'gtin', 'sale_price']);
    }

    public function emitNfce(CommercialDocument $sale): FiscalDocument
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            throw new InvalidArgumentException('Somente vendas podem emitir NFC-e.');
        }

        $authorized = $this->authorizedNfceForSale($sale);
        if ($authorized) {
            return $authorized;
        }

        $sale->loadMissing(['items', 'branch', 'parties.partner']);
        $this->pdvNfceService->calculateSale([
            'base_amount' => (float) $sale->total,
            'presencial_dispensa_licitacao' => true,
            'branch' => $sale->branch,
            'branch_id' => $sale->branch_id,
            'operation_nature_id' => $sale->operation_nature_id,
            'commercial_document' => $sale,
            'lines' => $sale->items->map(fn ($item) => [
                'type' => 'sale',
                'amount' => (float) $item->total,
            ])->all(),
        ]);

        return $this->fiscalDocumentService->emitFromOrigin($sale, FiscalDocumentType::Nfce);
    }

    /** @deprecated Use emitNfce() */
    public function emitNfceStub(CommercialDocument $sale): FiscalDocument
    {
        return $this->emitNfce($sale);
    }

    public function authorizedNfceForSale(CommercialDocument $sale): ?FiscalDocument
    {
        return $sale->fiscalDocuments()
            ->where('type', FiscalDocumentType::Nfce)
            ->where('status', 'authorized')
            ->first();
    }

    public function calculateExpectedCashBalance(PdvCashSession $session): float
    {
        $cashMethod = $this->resolveCashPaymentMethod();
        $opening = (float) $session->opening_balance;

        $cashSales = $this->sumSettledCashForSession($session, FinancialTitleType::Receivable, $cashMethod?->id);
        $cashRefunds = $this->sumSettledCashForSession($session, FinancialTitleType::Payable, $cashMethod?->id, true);
        $supplies = (float) $session->movements()->where('type', 'supply')->sum('amount');
        $withdrawals = (float) $session->movements()->where('type', 'withdrawal')->sum('amount');

        $openingFinancial = (float) $session->movements()
            ->where('type', 'opening')
            ->where('post_to_financial', true)
            ->sum('amount');

        $openingOperational = $openingFinancial > 0 ? $openingFinancial : $opening;

        return round($openingOperational + $cashSales - $cashRefunds + $supplies - $withdrawals, 2);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>|null  $payments
     * @return array<string, mixed>
     */
    private function buildSalePayload(
        PdvCashSession $session,
        array $items,
        array $data,
        ?array $payments,
        string $status,
    ): array {
        $warehouseId = $data['warehouse_id'] ?? Warehouse::query()
            ->where('branch_id', $session->branch_id)
            ->value('id');

        $salesChannelId = $data['sales_channel_id']
            ?? $this->pdvSettings->all()['default_sales_channel_id']
            ?? SalesChannel::query()
                ->where('name', 'Loja física')
                ->value('id');

        $payload = [
            'branch_id' => $session->branch_id,
            'warehouse_id' => $warehouseId,
            'pdv_session_id' => $session->id,
            'sales_channel_id' => $salesChannelId,
            'partner_id' => filled($data['partner_id'] ?? null)
                ? $data['partner_id']
                : $this->defaultConsumerPartner()?->id,
            'salesperson_id' => $data['salesperson_id'] ?? null,
            'issue_date' => now()->toDateString(),
            'discount' => (float) ($data['discount'] ?? 0),
            'presencial_sale' => true,
            'status' => $status,
            'created_by' => Auth::id(),
            'items' => $items,
        ];

        if ($payments !== null && count($payments) > 1) {
            $payload['payments'] = $payments;
            $payload['payment_terms'] = 'cash';
        } else {
            $payment = $payments[0] ?? $data;
            $payload['payment_method'] = $payment['payment_method'] ?? $data['payment_method'] ?? 'Dinheiro';
            $payload['payment_terms'] = $payment['payment_terms'] ?? $data['payment_terms'] ?? 'cash';
            $payload['installments_count'] = $payment['installments_count'] ?? $data['installments_count'] ?? 1;
        }

        $payload['metadata'] = $this->receivedPaymentMetadata($items, $data, $payments);

        return $payload;
    }

    /**
     * QA2-COM-064/065: o valor recebido acima do total é troco, e o troco só pode sair do dinheiro (forma única
     * ou pagamento múltiplo); a regra é conferida antes de gravar a venda e de transmitir a NFC-e.
     *
     * QA2-COM-076: a venda guarda o valor recebido (forma única) e o troco, porque a NFC-e é emitida antes de os
     * títulos existirem e declara cada forma pelo valor recebido (`vPag`) e o troco (`vTroco`).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>|null  $payments
     * @return array{received_amount?: float, change_amount?: float}
     */
    private function receivedPaymentMetadata(array $items, array $data, ?array $payments): array
    {
        $received = collect($payments ?? [])
            ->filter(fn ($payment) => is_array($payment) && isset($payment['amount']))
            ->values();

        if ($received->isEmpty()) {
            return [];
        }

        $total = round(
            collect($items)->sum(fn (array $item) => (float) ($item['total'] ?? 0)) - (float) ($data['discount'] ?? 0),
            2,
        );

        ['change' => $change] = $this->postingService->applyCashChange($received, max(0.0, $total));

        return array_filter([
            'received_amount' => $received->count() === 1 ? round((float) $received->first()['amount'], 2) : null,
            'change_amount' => $change > 0 ? round($change, 2) : null,
        ], fn ($value) => $value !== null);
    }

    private function postCashAdjustment(
        PdvCashSession $session,
        PdvCashMovement $movement,
        string $movementType,
        FinancialTitleType $type,
        float $amount,
        string $description,
        ?string $partnerId = null,
    ): void {
        if ($amount <= 0) {
            return;
        }

        $paymentMethod = $this->resolveCashPaymentMethod();
        $chartAccountId = $this->pdvSettings->chartOfAccountIdForCashMovement($movementType);
        $accountId = $session->financial_account_id ?? $paymentMethod?->financial_account_id;

        $title = $this->financialTitleService->create([
            'type' => $type,
            'status' => 'open',
            'partner_id' => $partnerId,
            'payment_method_id' => $paymentMethod?->id,
            'chart_of_account_id' => $chartAccountId,
            'cost_center_id' => $this->pdvSettings->costCenterId(),
            'description' => $description,
            'amount' => $amount,
            'gross_amount' => $amount,
            'due_date' => now()->toDateString(),
            'issue_date' => now()->toDateString(),
        ]);

        $settlement = $this->settlementService->settle($title, [
            'financial_account_id' => $accountId,
            'payment_method_id' => $paymentMethod?->id,
            'amount' => $amount,
            'settled_at' => now()->toDateString(),
            'notes' => $description,
        ]);

        $cashFlowEntry = CashFlowEntry::query()
            ->where('reference_type', FinancialSettlement::class)
            ->where('reference_id', $settlement->id)
            ->first();

        $movement->update([
            'financial_title_id' => $title->id,
            'financial_settlement_id' => $settlement->id,
            'cash_flow_entry_id' => $cashFlowEntry?->id,
            'payment_method_id' => $paymentMethod?->id,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>|null  $payments
     */
    private function upsertOpenCheckout(PdvCashSession $session, array $items, array $data, ?array $payments): CommercialDocument
    {
        $existingId = $data['sale_id'] ?? null;
        $payload = $this->buildSalePayload($session, $items, $data, $payments, CommercialDocumentStatus::Draft->value);
        $payload['metadata'] = array_merge($payload['metadata'] ?? [], ['pdv_checkout' => true]);

        if ($existingId) {
            $sale = CommercialDocument::query()
                ->where('id', $existingId)
                ->where('pdv_session_id', $session->id)
                ->firstOrFail();
            $this->assertOpenCheckout($sale);

            $sale = $this->saleService->update($sale, [
                'discount' => (float) ($data['discount'] ?? 0),
                'partner_id' => $payload['partner_id'] ?? null,
                'salesperson_id' => $payload['salesperson_id'] ?? null,
                'items' => $items,
            ]);
            // O pagamento salvo de novo substitui o anterior (forma única ↔ múltipla, recebido e troco).
            $sale->update([
                'metadata' => array_merge(Arr::except($sale->metadata ?? [], [
                    'payment_method', 'payment_terms', 'installments_count', 'payments', 'received_amount', 'change_amount',
                ]), array_filter([
                    'payment_method' => $payload['payment_method'] ?? null,
                    'payment_terms' => $payload['payment_terms'] ?? null,
                    'installments_count' => $payload['installments_count'] ?? null,
                    'payments' => $payload['payments'] ?? null,
                    'pdv_checkout' => true,
                ], fn ($value) => $value !== null && $value !== ''), $payload['metadata'] ?? []),
            ]);

            return $sale->fresh(['items', 'parties']);
        }

        return $this->saleService->create($payload);
    }

    private function assertOpenCheckout(CommercialDocument $sale): void
    {
        if ($sale->type !== CommercialDocumentType::Sale || blank($sale->pdv_session_id)) {
            throw new InvalidArgumentException('Somente a venda aberta do caixa pode ser alterada.');
        }

        if ((string) $sale->status !== CommercialDocumentStatus::Draft->value) {
            throw new InvalidArgumentException('A venda já foi confirmada e não pode voltar para o caixa.');
        }
    }

    private function isOpenCheckout(CommercialDocument $sale): bool
    {
        $metadata = $sale->metadata ?? [];

        if (($metadata['pdv_checkout'] ?? false) === true) {
            return true;
        }

        return $sale->fiscalDocuments->contains(
            fn (FiscalDocument $document) => $document->type === FiscalDocumentType::Nfce,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function presentOpenCheckout(CommercialDocument $sale): array
    {
        $metadata = $sale->metadata ?? [];
        $customer = $sale->parties->firstWhere('role', 'customer')
            ?? $sale->parties->firstWhere('role', 'client');
        $salesperson = $sale->parties->firstWhere('role', 'salesperson');

        return [
            'id' => $sale->id,
            'number' => $sale->number,
            'total' => (float) $sale->total,
            'discount' => (float) $sale->discount,
            'partner_id' => $customer?->partner_id,
            'salesperson_id' => $salesperson?->partner_id,
            'payment_method' => $metadata['payment_method'] ?? null,
            'payment_terms' => $metadata['payment_terms'] ?? 'cash',
            'installments_count' => $metadata['installments_count'] ?? 1,
            'payments' => $metadata['payments'] ?? null,
            'rejection' => $this->nfceRejectionMessage($sale),
            'items' => $sale->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'name' => $item->description ?: $item->product?->name,
                'sku' => $item->product?->sku,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) ($item->discount ?? 0),
                'total' => (float) $item->total,
            ])->values()->all(),
        ];
    }

    private function recordSaleMovement(PdvCashSession $session, CommercialDocument $sale): void
    {
        $exists = PdvCashMovement::query()
            ->where('pdv_cash_session_id', $session->id)
            ->where('commercial_document_id', $sale->id)
            ->where('type', 'sale')
            ->exists();

        if ($exists) {
            return;
        }

        $this->recordMovement($session, 'sale', (float) $sale->total, [
            'commercial_document_id' => $sale->id,
            'post_to_financial' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function recordMovement(PdvCashSession $session, string $type, float $amount, array $extra = []): PdvCashMovement
    {
        return PdvCashMovement::query()->create(array_merge([
            'pdv_cash_session_id' => $session->id,
            'type' => $type,
            'amount' => $amount,
            'created_by' => Auth::id(),
        ], $extra));
    }

    private function resolveCashPaymentMethod(): ?PaymentMethod
    {
        return PaymentMethod::query()
            ->where('name', 'Dinheiro')
            ->where('active', true)
            ->first();
    }

    private function assertSessionOpen(PdvCashSession $session): void
    {
        if ($session->status !== 'open') {
            throw new InvalidArgumentException('O caixa não está aberto.');
        }
    }

    private function sumSettledCashForSession(
        PdvCashSession $session,
        FinancialTitleType $type,
        ?string $cashPaymentMethodId,
        bool $returnsOnly = false,
    ): float {
        if (! $cashPaymentMethodId) {
            return 0;
        }

        $query = FinancialTitle::query()
            ->where('type', $type)
            ->where('payment_method_id', $cashPaymentMethodId)
            ->whereIn('commercial_document_id', function ($sub) use ($session, $returnsOnly) {
                $sub->select('id')
                    ->from('commercial_documents')
                    ->where('pdv_session_id', $session->id);

                if ($returnsOnly) {
                    $sub->where('type', CommercialDocumentType::SaleReturn->value);
                } else {
                    $sub->where('type', CommercialDocumentType::Sale->value);
                }
            })
            ->where('paid_amount', '>', 0);

        return round((float) $query->sum('paid_amount'), 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPaymentBreakdown(PdvCashSession $session): array
    {
        $titles = FinancialTitle::query()
            ->whereIn('commercial_document_id', function ($sub) use ($session) {
                $sub->select('id')
                    ->from('commercial_documents')
                    ->where('pdv_session_id', $session->id)
                    ->whereIn('type', [CommercialDocumentType::Sale->value, CommercialDocumentType::SaleReturn->value]);
            })
            ->with('paymentMethod')
            ->get();

        return $titles
            ->groupBy(fn (FinancialTitle $title) => $title->paymentMethod?->name ?? 'Outros')
            ->map(fn (Collection $group, string $name) => [
                'payment_method' => $name,
                'total' => round((float) $group->sum('amount'), 2),
                'paid' => round((float) $group->sum('paid_amount'), 2),
                'open' => round((float) $group->sum(fn (FinancialTitle $t) => $t->remainingAmount()), 2),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, float>
     */
    private function sectionTotals(PdvCashSession $session, string $type, ?PaymentMethod $cashMethod): array
    {
        $amount = (float) $session->movements()->where('type', $type)->sum('amount');

        return [
            'received' => $type === 'withdrawal' ? 0 : $amount,
            'paid' => $type === 'withdrawal' ? $amount : 0,
            'total' => $amount,
            'cash' => $cashMethod ? $amount : 0,
        ];
    }

    /**
     * @return array<string, float>
     */
    private function salesSectionTotals(PdvCashSession $session, ?PaymentMethod $cashMethod): array
    {
        $sales = $session->sales()->where('type', CommercialDocumentType::Sale)->get();
        $total = round((float) $sales->sum('total'), 2);
        $cashPaid = $cashMethod
            ? $this->sumSettledCashForSession($session, FinancialTitleType::Receivable, $cashMethod->id)
            : 0;

        return [
            'received' => $cashPaid,
            'open' => round($total - $cashPaid, 2),
            'total' => $total,
        ];
    }

    /**
     * @return array<string, float>
     */
    private function returnsSectionTotals(PdvCashSession $session, ?PaymentMethod $cashMethod): array
    {
        $returns = CommercialDocument::query()
            ->where('pdv_session_id', $session->id)
            ->where('type', CommercialDocumentType::SaleReturn)
            ->get();

        $total = round((float) $returns->sum('total'), 2);
        $cashPaid = $cashMethod
            ? $this->sumSettledCashForSession($session, FinancialTitleType::Payable, $cashMethod->id, true)
            : 0;

        return [
            'paid' => $cashPaid,
            'open' => round($total - $cashPaid, 2),
            'total' => $total,
        ];
    }

    private function broadcastSession(PdvCashSession $session): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        event(new PdvSessionUpdated(
            tenant('id'),
            $session->id,
            $this->sessionSummary($session->fresh()),
        ));
    }
}
