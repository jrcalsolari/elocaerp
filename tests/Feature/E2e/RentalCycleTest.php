<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\FinancialTitleType;
use App\Enums\PartnerType;
use App\Models\CommercialDocument;
use App\Models\FinancialAccount;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    e2eCaptureCentralPdo();
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

afterEach(function () {
    e2eRestoreCentralPdo();
});

test('locação rejeita gravação sem cliente e sem produtos', function () {
    $this->from(route('commercial.rentals.index'))
        ->post(route('commercial.rentals.store'), [])
        ->assertRedirect(route('commercial.rentals.index'))
        ->assertSessionHasErrors([
            'partner_id' => 'Selecione o cliente.',
            'items' => 'Adicione pelo menos um produto.',
        ]);
});

test('envio rejeita gravação sem locação', function () {
    $this->from(route('operation.shipments.index'))
        ->post(route('operation.shipments.store'), [])
        ->assertRedirect(route('operation.shipments.index'))
        ->assertSessionHasErrors([
            'commercial_document_id' => 'Selecione a locação do envio.',
            'items' => 'O campo itens é obrigatório.',
        ]);
});

test('título financeiro rejeita gravação sem tipo, valor e vencimento', function () {
    $this->from(route('financial.titles.receivable'))
        ->post(route('financial.titles.store'), [])
        ->assertRedirect(route('financial.titles.receivable'))
        ->assertSessionHasErrors([
            'type' => 'O campo tipo é obrigatório.',
            'amount' => 'Informe o valor do título.',
            'due_date' => 'Informe a data de vencimento.',
        ]);
});

test('ciclo de locação persiste cliente, item, envio, retorno, títulos e baixa', function () {
    $start = now()->toDateString();
    $end = now()->addDays(7)->toDateString();
    $due = now()->addDays(15)->toDateString();
    $payableDue = now()->addDays(20)->toDateString();
    $issue = now()->toDateString();

    $this->post(route('partners.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Cliente Ciclo E2E',
        'document' => '91827364000103',
        'email' => 'cliente.ciclo@gestaohub.test',
        'is_client' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post(route('partners.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Transportadora Ciclo E2E',
        'document' => '81726354000110',
        'is_carrier' => true,
        'is_supplier' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post(route('products.store'), [
        'sku' => 'E2E-CICLO-001',
        'name' => 'Betoneira Ciclo E2E',
        'control_mode' => ControlMode::QuantityUntracked->value,
        'rental_enabled' => true,
        'sale_enabled' => false,
        'tracks_stock' => false,
        'sale_price' => 250,
        'status' => 'active',
    ])->assertRedirect()->assertSessionHasNoErrors();

    [$clientId, $carrierId, $productId, $warehouseId, $paymentMethodId, $accountId] = withTenant(function () {
        $clientId = Partner::query()->where('email', 'cliente.ciclo@gestaohub.test')->value('id');
        $carrierId = Partner::query()->where('name', 'Transportadora Ciclo E2E')->value('id');
        $productId = Product::query()->where('sku', 'E2E-CICLO-001')->value('id');
        $warehouseId = Warehouse::query()->where('active', true)->value('id');
        $paymentMethodId = PaymentMethod::query()->where('active', true)->value('id');
        $accountId = FinancialAccount::query()->where('active', true)->value('id');

        expect($clientId)->not->toBeNull()
            ->and($carrierId)->not->toBeNull()
            ->and($productId)->not->toBeNull()
            ->and($warehouseId)->not->toBeNull()
            ->and($paymentMethodId)->not->toBeNull()
            ->and($accountId)->not->toBeNull();

        return [$clientId, $carrierId, $productId, $warehouseId, $paymentMethodId, $accountId];
    });

    $this->from(route('commercial.rentals.index'))
        ->post(route('commercial.rentals.store'), [
            'partner_id' => $clientId,
            'issue_date' => $issue,
            'start_date' => $start,
            'end_date' => $end,
            'initial_status' => 'active',
            'operation_type' => 'rental',
            'notes' => 'Locação ciclo E2E',
            'billing_next_due_date' => $due,
            'invoice_generate_days_before' => 5,
            'billing_frequency' => '1 month',
            'billing_repeat_mode' => 'forever',
            'payment_method_id' => $paymentMethodId,
            'billing_email_mode' => 'none',
            'generate_first_invoice' => false,
            'items' => [[
                'product_id' => $productId,
                'description' => 'Betoneira 400L',
                'quantity' => 2,
                'unit_price' => 250,
            ]],
        ])
        ->assertRedirect(route('commercial.rentals.index'))
        ->assertSessionHasNoErrors();

    $rentalId = withTenant(function () use ($clientId, $productId, $start, $end, $issue, $due) {
        $rental = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->where('notes', 'Locação ciclo E2E')
            ->first();

        expect($rental)->not->toBeNull()
            ->and($rental->status)->toBe(CommercialDocumentStatus::Draft->value)
            ->and($rental->issue_date?->toDateString())->toBe($issue)
            ->and($rental->start_date?->toDateString())->toBe($start)
            ->and($rental->end_date?->toDateString())->toBe($end)
            ->and($rental->customer?->partner_id)->toBe($clientId)
            ->and($rental->metadata['billing_next_due_date'] ?? null)->toBe($due)
            ->and($rental->metadata['billing_frequency'] ?? null)->toBe('1 month')
            ->and($rental->metadata['invoice_generate_days_before'] ?? null)->toBe(5)
            ->and((float) $rental->total)->toBe(500.0);

        $item = $rental->items->first();

        expect($item)->not->toBeNull()
            ->and($item->product_id)->toBe($productId)
            ->and($item->description)->toBe('Betoneira 400L')
            ->and((float) $item->quantity)->toBe(2.0)
            ->and((float) $item->unit_price)->toBe(250.0)
            ->and($rental->billingCycles)->toHaveCount(1)
            ->and((float) $rental->billingCycles->first()->amount)->toBe(500.0);

        return $rental->id;
    });

    // A locação nasce em rascunho; o envio exige a locação aprovada.
    $this->from(route('commercial.rentals.index'))
        ->post(route('commercial.rentals.transition', $rentalId), ['status' => 'approved'])
        ->assertRedirect(route('commercial.rentals.index'))
        ->assertSessionHasNoErrors();

    $this->from(route('operation.shipments.index'))
        ->post(route('operation.shipments.store'), [
            'commercial_document_id' => $rentalId,
            'warehouse_id' => $warehouseId,
            'carrier_id' => $carrierId,
            'scheduled_date' => $start,
            'notes' => 'Envio ciclo E2E',
            'items' => [[
                'product_id' => $productId,
                'quantity' => 2,
            ]],
        ])
        ->assertRedirect(route('operation.shipments.index'))
        ->assertSessionHasNoErrors();

    withTenant(function () use ($rentalId, $carrierId, $warehouseId, $productId, $start) {
        $shipment = Shipment::query()->where('notes', 'Envio ciclo E2E')->first();

        expect($shipment)->not->toBeNull()
            ->and($shipment->origin_document_id)->toBe($rentalId)
            ->and($shipment->warehouse_id)->toBe($warehouseId)
            ->and($shipment->scheduled_date?->toDateString())->toBe($start)
            ->and($shipment->status)->toBe('shipped')
            ->and($shipment->resolveCarrierId())->toBe($carrierId)
            ->and((float) $shipment->items->first()->quantity)->toBe(2.0)
            ->and($shipment->items->first()->product_id)->toBe($productId);
    });

    $this->from(route('operation.rental-returns.index'))
        ->post(route('operation.rental-returns.store'), [
            'commercial_document_id' => $rentalId,
            'warehouse_id' => $warehouseId,
            'returned_at' => $end,
            'notes' => 'Retorno ciclo E2E',
            'items' => [[
                'product_id' => $productId,
                'quantity' => 2,
                'condition' => 'good',
            ]],
        ])
        ->assertRedirect(route('operation.rental-returns.index'))
        ->assertSessionHasNoErrors();

    withTenant(function () use ($rentalId, $productId, $end) {
        $return = ReturnEntry::query()->where('notes', 'Retorno ciclo E2E')->first();

        expect($return)->not->toBeNull()
            ->and($return->origin_document_id)->toBe($rentalId)
            ->and($return->occurred_at?->toDateString())->toBe($end)
            ->and($return->status)->toBe('received')
            ->and($return->items->first()->product_id)->toBe($productId)
            ->and((float) $return->items->first()->quantity)->toBe(2.0)
            ->and($return->items->first()->condition)->toBe('good');
    });

    $this->from(route('financial.titles.receivable'))
        ->post(route('financial.titles.store'), [
            'type' => FinancialTitleType::Receivable->value,
            'partner_id' => $clientId,
            'commercial_document_id' => $rentalId,
            'payment_method_id' => $paymentMethodId,
            'description' => 'Receber ciclo E2E',
            'amount' => 500,
            'gross_amount' => 530,
            'interest_amount' => 15.50,
            'discount_amount' => 5,
            'withholding_amount' => 2.25,
            'due_date' => $due,
            'issue_date' => $issue,
            'competence_date' => $issue,
            'notes' => 'Título a receber do ciclo',
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Título financeiro criado.');

    $this->from(route('financial.titles.payable'))
        ->post(route('financial.titles.store'), [
            'type' => FinancialTitleType::Payable->value,
            'partner_id' => $carrierId,
            'description' => 'Pagar frete ciclo E2E',
            'amount' => 80,
            'due_date' => $payableDue,
            'issue_date' => $issue,
            'notes' => 'Frete do envio',
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Título financeiro criado.');

    $receivableId = withTenant(function () use ($clientId, $rentalId, $paymentMethodId, $due, $issue, $carrierId, $payableDue) {
        $receivable = FinancialTitle::query()->where('description', 'Receber ciclo E2E')->first();
        $payable = FinancialTitle::query()->where('description', 'Pagar frete ciclo E2E')->first();

        expect($receivable)->not->toBeNull()
            ->and($receivable->type)->toBe(FinancialTitleType::Receivable)
            ->and($receivable->partner_id)->toBe($clientId)
            ->and($receivable->commercial_document_id)->toBe($rentalId)
            ->and($receivable->payment_method_id)->toBe($paymentMethodId)
            ->and((float) $receivable->amount)->toBe(500.0)
            ->and((float) $receivable->gross_amount)->toBe(530.0)
            ->and((float) $receivable->interest_amount)->toBe(15.50)
            ->and((float) $receivable->discount_amount)->toBe(5.0)
            ->and((float) $receivable->withholding_amount)->toBe(2.25)
            ->and($receivable->due_date?->toDateString())->toBe($due)
            ->and($receivable->issue_date?->toDateString())->toBe($issue)
            ->and($receivable->competence_date?->toDateString())->toBe($issue)
            ->and($receivable->notes)->toBe('Título a receber do ciclo')
            ->and($receivable->status)->toBe('open')
            ->and($payable)->not->toBeNull()
            ->and($payable->type)->toBe(FinancialTitleType::Payable)
            ->and($payable->partner_id)->toBe($carrierId)
            ->and((float) $payable->amount)->toBe(80.0)
            ->and($payable->due_date?->toDateString())->toBe($payableDue)
            ->and($payable->notes)->toBe('Frete do envio')
            ->and($payable->status)->toBe('open');

        return $receivable->id;
    });

    $this->from(route('financial.settlements.index'))
        ->post(route('financial.settlements.store'), [
            'financial_title_id' => $receivableId,
            'financial_account_id' => $accountId,
            'payment_method_id' => $paymentMethodId,
            'amount' => 500,
            'settled_at' => $issue,
            'notes' => 'Baixa integral do ciclo',
        ])
        ->assertRedirect(route('financial.settlements.index'))
        ->assertSessionHas('success', 'Baixa registrada.');

    withTenant(function () use ($receivableId, $accountId, $paymentMethodId, $issue) {
        $receivable = FinancialTitle::query()->findOrFail($receivableId);
        $settlement = FinancialSettlement::query()->where('financial_title_id', $receivableId)->first();

        expect($receivable->status)->toBe('paid')
            ->and($settlement)->not->toBeNull()
            ->and((float) $settlement->amount)->toBe(500.0)
            ->and($settlement->financial_account_id)->toBe($accountId)
            ->and($settlement->payment_method_id)->toBe($paymentMethodId)
            ->and($settlement->settled_at?->toDateString())->toBe($issue)
            ->and($settlement->notes)->toBe('Baixa integral do ciclo');
    });
});
