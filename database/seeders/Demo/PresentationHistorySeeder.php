<?php

namespace Database\Seeders\Demo;

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Financial\SettlementService;
use App\Services\Fiscal\BillingCycleGeneratorService;
use App\Services\Fiscal\BillingRecurringService;
use App\Services\Operation\ShipmentService;
use App\Services\Stock\StockService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Histórico de 13 meses para o tenant da apresentação: receitas e despesas baixadas mês a mês
 * (pelo SettlementService, que gera os lançamentos de caixa lidos pelo DRE e pelo fluxo de caixa),
 * documentos comerciais distribuídos no tempo e uma NF-e rejeitada corrigível para o copiloto fiscal.
 *
 * Roda dentro do tenant já populado pelo DemoTenantSeeder. Idempotente.
 */
class PresentationHistorySeeder extends Seeder
{
    private const HISTORY_MARKER = 'Histórico apresentação';

    private const REJECTED_NUMBER = '4127';

    /** Consumíveis vendidos no PDV balcão. */
    private const COUNTER_SKUS = ['LUV-NIT', 'CAP-ABA', 'OCU-PRO', 'DIS-115', 'DIS-180', 'BRO-SDS10', 'FIT-ZEB', 'CONE-75', 'LON-4X5', 'ARG-AC3', 'MAR-BOR'];

    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@gestaohub.test')->first();

        if ($admin) {
            Auth::login($admin);
        }

        $this->seedMonthlyFinancialHistory();
        $this->polishCommercialDocuments();
        $this->polishOperationalDocuments();
        $this->spreadCommercialDocumentsOverTime();
        $this->stageUpcomingRentalEndings();
        $this->dispatchApprovedRentals();
        $this->scheduleRecurringBilling();
        $this->seedRejectedInvoice();
        $this->enableCounterProducts();
        $this->enableFieldModules();

        Auth::logout();
    }

    private function seedMonthlyFinancialHistory(): void
    {
        if (FinancialTitle::query()->where('notes', self::HISTORY_MARKER)->exists()) {
            return;
        }

        $accounts = $this->ensureChartOfAccounts();
        $clients = Partner::query()->where('is_client', true)->where('status', 'active')->orderBy('name')->get();
        $suppliers = Partner::query()->where('is_supplier', true)->orderBy('name')->get();
        $financialAccount = FinancialAccount::query()->where('name', 'Conta Corrente Principal')->first()
            ?? FinancialAccount::query()->where('type', 'bank')->first();
        $paymentMethod = PaymentMethod::query()->where('active', true)->first();
        $costCenter = CostCenter::query()->where('code', 'CC01')->first();

        if ($clients->isEmpty() || $suppliers->isEmpty() || $financialAccount === null) {
            return;
        }

        $settlements = app(SettlementService::class);
        $today = CarbonImmutable::today();

        for ($offset = 12; $offset >= 0; $offset--) {
            $month = $today->subMonthsNoOverflow($offset)->startOfMonth();
            $lastDay = $offset === 0 ? max(1, $today->day - 1) : $month->daysInMonth;
            $elapsed = $lastDay / $month->daysInMonth;
            $growth = 1 + (12 - $offset) * 0.04;
            $season = 1 + 0.05 * sin(($month->month - 9) / 12 * 2 * M_PI);
            $rentalRevenue = 148000 * $growth * $season * $elapsed;
            $salesRevenue = 41000 * $growth * $season * $elapsed;

            $lines = [
                ['receivable', 'rental', 'Locação de equipamentos', $rentalRevenue, 9],
                ['receivable', 'sales', 'Venda de produtos', $salesRevenue, 5],
                ['payable', 'taxes', 'Impostos sobre o faturamento', ($rentalRevenue + $salesRevenue) * 0.0865, 1],
                ['payable', 'maintenance', 'Peças e manutenção de equipamentos', $rentalRevenue * 0.21, 3],
                ['payable', 'payroll', 'Folha de pagamento e encargos', 52000 * (1 + (12 - $offset) * 0.015) * $elapsed, 1],
                ['payable', 'rent', 'Aluguel do galpão', 14500 * $elapsed, 1],
                ['payable', 'marketing', 'Marketing digital', 6200 * $season * $elapsed, 1],
                ['payable', 'bank_fees', 'Tarifas bancárias', (780 + 25 * (12 - $offset)) * $elapsed, 1],
            ];

            foreach ($lines as $lineIndex => [$kind, $accountKey, $label, $total, $parts]) {
                for ($part = 0; $part < $parts; $part++) {
                    $day = min($lastDay, max(1, (int) round(($part + 1) * $lastDay / ($parts + 1)) + ($lineIndex % 3)));
                    $date = $month->setDay($day);
                    $amount = round($total / $parts * (0.9 + (($part * 7 + $lineIndex * 3) % 5) * 0.05), 2);
                    $isReceivable = $kind === 'receivable';
                    $partner = $isReceivable
                        ? $clients[($offset * 7 + $part * 3 + $lineIndex) % $clients->count()]
                        : $suppliers[($offset + $part + $lineIndex) % $suppliers->count()];

                    $title = FinancialTitle::query()->create([
                        'uuid' => (string) Str::uuid(),
                        'type' => $isReceivable ? FinancialTitleType::Receivable : FinancialTitleType::Payable,
                        'status' => 'open',
                        'partner_id' => $partner->id,
                        'chart_of_account_id' => $accounts[$accountKey]->id,
                        'cost_center_id' => $costCenter?->id,
                        'payment_method_id' => $paymentMethod?->id,
                        'amount' => $amount,
                        'paid_amount' => 0,
                        'issue_date' => $date->subDays(3 + ($part % 4))->toDateString(),
                        'competence_date' => $date->toDateString(),
                        'due_date' => $date->toDateString(),
                        'description' => $isReceivable || $parts > 1
                            ? $label.' — '.$partner->name
                            : $label.' '.$month->format('m/Y'),
                        'notes' => self::HISTORY_MARKER,
                    ]);

                    $settlements->settle($title, [
                        'financial_account_id' => $financialAccount->id,
                        'payment_method_id' => $paymentMethod?->id,
                        'amount' => $amount,
                        'settled_at' => $date->toDateString(),
                        'notes' => self::HISTORY_MARKER,
                    ]);
                }
            }
        }
    }

    /**
     * @return array<string, ChartOfAccount>
     */
    private function ensureChartOfAccounts(): array
    {
        $definitions = [
            'rental' => ['3.1.01', 'Receita de locação', 'revenue', 'Receita bruta'],
            'sales' => ['3.1.04', 'Vendas de produtos', 'revenue', 'Receita bruta'],
            'taxes' => ['3.2.01', 'Impostos sobre faturamento', 'expense', 'Deduções da receita'],
            'maintenance' => ['4.1.01', 'Manutenção de equipamentos', 'expense', 'Custo dos serviços prestados'],
            'payroll' => ['4.2.01', 'Salários e encargos', 'expense', 'Despesas operacionais'],
            'rent' => ['4.2.02', 'Aluguel do galpão', 'expense', 'Despesas operacionais'],
            'marketing' => ['4.2.03', 'Marketing e vendas', 'expense', 'Despesas operacionais'],
            'bank_fees' => ['4.3.01', 'Tarifas bancárias', 'expense', 'Resultado financeiro'],
        ];

        $accounts = [];

        foreach ($definitions as $key => [$code, $name, $type, $dreGroup]) {
            $account = ChartOfAccount::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'type' => $type, 'active' => true],
            );

            if (blank($account->dre_group)) {
                $account->update(['dre_group' => $dreGroup]);
            }

            $accounts[$key] = $account;
        }

        return $accounts;
    }

    /**
     * Os documentos do volume demo nascem todos hoje; aqui eles são distribuídos nos últimos 6 meses
     * para os gráficos mensais do Cockpit terem curva.
     */
    /**
     * Deixa os documentos do demo com cara de empresa real: numeração sequencial das locações (o demo usa
     * códigos técnicos como LOC-DEMO-SIGNED-03) e quantidades de obra nas vendas/orçamentos em rascunho.
     */
    private function polishCommercialDocuments(): void
    {
        $this->renumber(CommercialDocumentType::Rental, 'LOC-2026-%03d', fn ($query) => $query->where('number', 'like', '%DEMO%'));
        $this->renumber(CommercialDocumentType::Quotation, 'ORC-2026-%03d', fn ($query) => $query->where('number', 'not like', 'ORC-2026-%'));

        $companies = Partner::query()->where('is_client', true)->where('type', 'pj')->whereNotNull('document')
            ->where('name', 'not like', '%consumidor%')->orderBy('name')->pluck('id');
        $consumer = Partner::query()->where('name', 'like', '%consumidor%')->pluck('id');

        if ($companies->isNotEmpty() && $consumer->isNotEmpty()) {
            $documentIds = CommercialDocument::query()
                ->whereIn('type', [CommercialDocumentType::Rental, CommercialDocumentType::Quotation])
                ->pluck('id');
            DB::table('commercial_document_parties')
                ->whereIn('commercial_document_id', $documentIds)
                ->whereIn('partner_id', $consumer)
                ->orderBy('id')
                ->get(['id'])
                ->each(fn ($party, $index) => DB::table('commercial_document_parties')
                    ->where('id', $party->id)
                    ->update(['partner_id' => $companies[($index * 3) % $companies->count()]]));
        }

        $documents = CommercialDocument::query()
            ->whereIn('type', [CommercialDocumentType::Sale, CommercialDocumentType::Quotation])
            ->where('status', 'draft')
            ->whereDoesntHave('fiscalDocuments')
            ->with('items.product')
            ->orderBy('number')
            ->get();

        foreach ($documents as $index => $document) {
            $subtotal = 0.0;

            $isQuotation = $document->type === CommercialDocumentType::Quotation;

            foreach ($document->items as $itemIndex => $item) {
                $serialized = $item->product?->control_mode === ControlMode::Serialized;
                $quantity = match (true) {
                    $item->asset_id !== null => (float) $item->quantity,
                    ! $serialized => 6 + (($index * 7 + $itemIndex * 5) % 9) * 4,
                    $isQuotation => 2 + (($index * 3 + $itemIndex) % 5),
                    default => (float) $item->quantity,
                };
                $total = round($quantity * (float) $item->unit_price - (float) $item->discount, 2);
                $item->forceFill(['quantity' => $quantity, 'total' => $total])->save();
                $subtotal += $total;
            }

            if ($document->items->isNotEmpty()) {
                $document->forceFill([
                    'subtotal' => $subtotal,
                    'total' => round($subtotal - (float) $document->discount + (float) ($document->freight_amount ?? 0), 2),
                ])->save();
            }
        }

        $this->scaleRentalsToMonthlyFees();

        $quotations = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Quotation)
            ->where('status', 'draft')
            ->orderBy('number')
            ->get(['id']);
        $last = max(1, $quotations->count() - 1);

        foreach ($quotations as $index => $quotation) {
            $issueDate = today()->subDays((int) round(($last - $index) * 24 / $last));
            CommercialDocument::query()->whereKey($quotation->id)
                ->update(['issue_date' => $issueDate->toDateString(), 'valid_until' => $issueDate->copy()->addDays(30)->toDateString()]);
        }
    }

    /**
     * Os contratos de demonstração trazem o valor da diária como mensalidade (R$ 12, R$ 45…).
     * Para a apresentação, cada locação passa a ter uma mensalidade plausível, e os ciclos ainda
     * não faturados acompanham o novo valor.
     */
    private function scaleRentalsToMonthlyFees(): void
    {
        $monthlyFees = [4800, 2350, 6900, 3150, 8400, 1980, 5600, 2750, 7300, 3900];

        CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('total', '>', 0)
            ->where('total', '<', 1500)
            ->with('items')
            ->orderBy('number')
            ->get()
            ->each(function (CommercialDocument $rental, int $index) use ($monthlyFees): void {
                $factor = max(1, (int) round($monthlyFees[$index % count($monthlyFees)] / (float) $rental->total));

                foreach ($rental->items as $item) {
                    $item->forceFill([
                        'unit_price' => round((float) $item->unit_price * $factor, 2),
                        'discount' => round((float) $item->discount * $factor, 2),
                        'total' => round((float) $item->total * $factor, 2),
                    ])->save();
                }

                $rental->forceFill([
                    'subtotal' => round((float) $rental->subtotal * $factor, 2),
                    'total' => round((float) $rental->total * $factor, 2),
                ])->save();

                DB::table('billing_cycles')
                    ->where('commercial_document_id', $rental->id)
                    ->where('status', 'pending')
                    ->update(['amount' => DB::raw('ROUND(amount * '.$factor.', 2)')]);
            });
    }

    /**
     * Chamados e ordens de serviço com cara de operação real: situações variadas (sem efeito financeiro ou de estoque),
     * chamados distribuídos entre os contratos ativos e aberturas espalhadas pelos últimos dias.
     */
    private function polishOperationalDocuments(): void
    {
        $rentals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->orderBy('number')
            ->get(['id']);
        $tickets = CommercialDocument::query()->where('type', CommercialDocumentType::Ticket)->orderBy('number')->get(['id']);
        $ticketStatuses = ['open', 'in_progress', 'open', 'waiting', 'in_progress', 'resolved', 'open', 'resolved'];

        foreach ($tickets as $index => $ticket) {
            $status = $ticketStatuses[$index % count($ticketStatuses)];
            $atRisk = in_array($index, [1, 4], true);
            $openedAt = $status === 'open' ? now()->subMinutes(35 + $index * 6) : now()->subHours(6 + $index * 7);
            $attributes = ['status' => $status, 'created_at' => $openedAt];

            if ($rentals->isNotEmpty()) {
                $rental = $rentals[$index % $rentals->count()];
                $attributes['parent_id'] = $rental->id;
                $customerId = DB::table('commercial_document_parties')
                    ->where('commercial_document_id', $rental->id)
                    ->whereIn('role', ['client', 'customer'])
                    ->value('partner_id');

                if ($customerId) {
                    DB::table('commercial_document_parties')
                        ->where('commercial_document_id', $ticket->id)
                        ->where('role', 'customer')
                        ->update(['partner_id' => $customerId]);
                }
            }

            CommercialDocument::query()->whereKey($ticket->id)->update($attributes);

            $elapsedMinutes = (int) $openedAt->diffInMinutes(now());
            DB::table('ticket_details')->where('commercial_document_id', $ticket->id)->update([
                'first_response_due_at' => $openedAt->copy()->addHours(4),
                'first_responded_at' => $status === 'open' ? null : $openedAt->copy()->addMinutes(25 + $index),
                'resolution_due_at' => $atRisk ? now()->addMinutes(40) : now()->addMinutes($elapsedMinutes + 1440),
                'resolved_at' => $status === 'resolved' ? $openedAt->copy()->addHours(5) : null,
            ]);
        }

        $orderStatuses = ['open', 'in_progress', 'open', 'waiting_parts', 'in_progress'];

        CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('status', 'open')
            ->orderBy('number')
            ->get(['id'])
            ->each(fn ($order, $index) => CommercialDocument::query()->whereKey($order->id)->update([
                'status' => $orderStatuses[$index % count($orderStatuses)],
                'created_at' => now()->subHours(5 + $index * 11),
            ]));
    }

    /**
     * Renumera documentos de demonstração para a sequência comercial do ano (ex.: ORC-2026-007).
     *
     * @param  callable(Builder): mixed  $scope
     */
    private function renumber(CommercialDocumentType $type, string $format, callable $scope): void
    {
        $prefix = strstr($format, '%', true);
        $query = CommercialDocument::query()->where('type', $type)->orderBy('created_at')->orderBy('number');
        $scope($query);
        $documents = $query->get(['id']);
        $next = CommercialDocument::query()->where('type', $type)->where('number', 'like', $prefix.'%')->count() + 1;

        foreach ($documents as $document) {
            do {
                $number = sprintf($format, $next++);
            } while (CommercialDocument::query()->where('number', $number)->exists());

            CommercialDocument::query()->whereKey($document->id)->update(['number' => $number]);
        }
    }

    private function spreadCommercialDocumentsOverTime(): void
    {
        $types = [
            CommercialDocumentType::Quotation,
            CommercialDocumentType::Rental,
            CommercialDocumentType::Sale,
        ];

        foreach ($types as $type) {
            $documents = CommercialDocument::query()
                ->where('type', $type)
                ->where('created_at', '>=', now()->subDays(2))
                ->orderBy('number')
                ->get(['id']);

            foreach ($documents as $index => $document) {
                $monthsBack = $index % 6;
                $createdAt = now()->subMonthsNoOverflow($monthsBack)->subDays(($index * 5) % 20);

                if ($createdAt->isFuture()) {
                    $createdAt = now();
                }

                CommercialDocument::query()->whereKey($document->id)->update(['created_at' => $createdAt]);
            }
        }
    }

    /**
     * Locações em andamento terminam ao longo das próximas semanas (e não todas na semana passada): a carteira
     * fica viva para "locação perto do fim", renovação e telas de contratos vencendo.
     */
    private function stageUpcomingRentalEndings(): void
    {
        $offsets = [3, 6, 8, 11, 13, 16, 19, 22, 25, 28, 36, 44, 52, 60];

        CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereNotIn('status', ['draft', 'cancelled', 'finished', 'closed'])
            ->orderBy('number')
            ->get(['id'])
            ->each(function (CommercialDocument $rental, int $index) use ($offsets): void {
                $endDate = now()->startOfDay()->addDays($offsets[$index % count($offsets)] + intdiv($index, count($offsets)) * 2);
                $startDate = $endDate->copy()->subDays(45 + ($index % 4) * 15);

                CommercialDocument::query()->whereKey($rental->id)->update([
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                ]);
            });
    }

    /**
     * Envia pelo fluxo real (ShipmentService) os equipamentos das locações aprovadas: a locação passa a
     * ativa e os equipamentos ficam com o cliente, então o Cockpit mostra frota ocupada de verdade.
     */
    private function dispatchApprovedRentals(): void
    {
        $shipments = app(ShipmentService::class);
        $carrierId = Partner::query()->where('is_carrier', true)->orderBy('name')->value('id');
        $mainWarehouseId = Warehouse::query()->where('active', true)->orderBy('code')->value('id');

        $rentals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereIn('status', ['approved', 'reserved', 'signed'])
            ->with('items.product')
            ->orderBy('number')
            ->get();

        foreach ($rentals as $index => $rental) {
            $warehouseId = $rental->warehouse_id ?? $mainWarehouseId;
            $items = [];

            foreach ($rental->items as $line) {
                if ($line->product === null || $line->product->is_service) {
                    continue;
                }

                $quantity = max(1, (int) round((float) $line->quantity));

                if ($line->product->control_mode === ControlMode::Serialized) {
                    $assetIds = Asset::query()
                        ->where('product_id', $line->product_id)
                        ->where('status', 'available')
                        ->when($warehouseId, fn ($query) => $query->where('warehouse_id', $warehouseId))
                        ->limit($quantity)
                        ->pluck('id');

                    foreach ($assetIds as $assetId) {
                        $items[] = ['product_id' => $line->product_id, 'asset_id' => $assetId, 'quantity' => 1];
                    }

                    continue;
                }

                $items[] = ['product_id' => $line->product_id, 'quantity' => $quantity];
            }

            if ($items === []) {
                continue;
            }

            try {
                $shipments->create([
                    'commercial_document_id' => $rental->id,
                    'warehouse_id' => $warehouseId,
                    'carrier_id' => $carrierId,
                    'scheduled_date' => now()->subDays(3 + $index)->toDateString(),
                    'notes' => 'Envio para a obra do cliente',
                    'items' => $items,
                ]);
            } catch (Throwable) {
                continue;
            }
        }
    }

    /**
     * Agenda o faturamento mensal das locações ativas (vencimentos espalhados ao longo do mês) e roda a
     * rotina diária real: os ciclos que já passaram da data de geração saem faturados, os demais ficam no
     * calendário como "gerar fatura" / "vencimento".
     */
    private function scheduleRecurringBilling(): void
    {
        $generator = app(BillingCycleGeneratorService::class);
        $paymentMethodId = PaymentMethod::query()->where('active', true)->value('id');

        $rentals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('status', 'active')
            ->where('total', '>', 0)
            ->orderBy('number')
            ->get();

        foreach ($rentals as $index => $rental) {
            if ($rental->billingCycles()->exists()) {
                continue;
            }

            $metadata = array_merge($rental->metadata ?? [], [
                'operation_type' => 'rental',
                'billing_next_due_date' => now()->startOfMonth()->addDays(($index * 4) % 27)->toDateString(),
                'billing_frequency' => '1 month',
                'billing_repeat_mode' => 'forever',
                'invoice_generate_days_before' => 5,
                'payment_method_id' => $paymentMethodId,
                'billing_email_mode' => 'none',
            ]);

            $rental->update(['metadata' => $metadata]);
            $generator->generateFromRentalMetadata($rental->fresh(), $metadata);
        }

        app(BillingRecurringService::class)->process(now()->startOfDay());
    }

    /**
     * NF-e de venda rejeitada pela SEFAZ (232 — IE do destinatário não informada) para um cliente
     * contribuinte sem inscrição estadual: o copiloto de rejeição consegue corrigir pelo cadastro.
     */
    private function seedRejectedInvoice(): void
    {
        if (FiscalDocument::query()->where('number', self::REJECTED_NUMBER)->exists()) {
            return;
        }

        $sale = CommercialDocument::query()
            ->with('items.product.ncm')
            ->where('type', CommercialDocumentType::Sale)
            ->whereNot('status', 'cancelled')
            ->whereHas('parties', fn ($query) => $query
                ->whereIn('role', ['client', 'customer'])
                ->whereHas('partner', fn ($partner) => $partner->where('type', 'pj')))
            ->orderByDesc('total')
            ->first();

        $partnerId = $sale?->parties()->whereIn('role', ['client', 'customer'])->value('partner_id')
            ?? Partner::query()->where('is_client', true)->where('type', 'pj')->orderBy('name')->value('id');
        $partner = Partner::query()->find($partnerId);

        if ($partner === null) {
            return;
        }

        $partner->update([
            'ind_ie_dest' => 1,
            'state_registration' => null,
        ]);

        $issuedAt = now()->subHours(3);
        $total = (float) ($sale?->total ?? 4870.00);

        $document = FiscalDocument::query()->create([
            'uuid' => (string) Str::uuid(),
            'number' => self::REJECTED_NUMBER,
            'type' => FiscalDocumentType::Nfe,
            'status' => 'rejected',
            'model' => '55',
            'series' => '1',
            'environment' => 'homologation',
            'status_code' => '232',
            'status_message' => 'Rejeição: IE do destinatário não informada',
            'partner_id' => $partner->id,
            'commercial_document_id' => $sale?->id,
            'branch_id' => $sale?->branch_id ?? Branch::query()->where('is_main', true)->value('id'),
            'issue_date' => $issuedAt,
            'competence_date' => $issuedAt,
            'subtotal' => $total,
            'tax_total' => 0,
            'total' => $total,
            'gross_amount' => $total,
            'net_amount' => $total,
        ]);

        foreach ($sale?->items ?? [] as $item) {
            $document->items()->create([
                'product_id' => $item->product_id,
                'description' => $item->description ?: $item->product?->name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'total' => $item->total,
                'cfop' => '5102',
                'ncm' => $item->product?->ncm?->code,
                'u_trib' => $item->product?->unit ?? 'UN',
                'q_trib' => $item->quantity,
            ]);
        }
    }

    /**
     * PDV balcão vende consumíveis da obra (EPI, discos, brocas); equipamentos de locação ficam fora.
     */
    private function enableCounterProducts(): void
    {
        Product::query()
            ->where('is_service', false)
            ->where('control_mode', ControlMode::QuantityTracked)
            ->where('sale_price', '<', 100)
            ->whereIn('sku', self::COUNTER_SKUS)
            ->update(['pdv_enabled' => true]);

        $warehouse = Warehouse::query()
            ->whereHas('branch', fn ($query) => $query->where('is_main', true))
            ->first() ?? Warehouse::query()->orderBy('created_at')->first();

        if ($warehouse !== null) {
            $stock = app(StockService::class);

            foreach (Product::query()->whereIn('sku', self::COUNTER_SKUS)->get() as $product) {
                $missing = 60 - (float) $stock->getBalance($product, $warehouse)->quantity;

                if ($missing > 0) {
                    $stock->adjust($product, $warehouse, $missing, 'Saldo demo PDV balcão');
                }
            }
        }

        Product::query()
            ->where('control_mode', ControlMode::Serialized)
            ->orWhereIn('sku', ['MP-001', 'SERR-MARM'])
            ->update(['pdv_enabled' => false]);
    }

    /**
     * A empresa da apresentação contratou todos os módulos de campo (roteirização, SLA, frota…).
     */
    private function enableFieldModules(): void
    {
        $modules = collect(FieldModuleRegistry::catalog())->mapWithKeys(fn (array $module) => [$module['key'] => true])->all();

        app(FieldModuleRegistry::class)->sync($modules);
    }
}
