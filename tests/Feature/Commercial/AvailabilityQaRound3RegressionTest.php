<?php

use App\Enums\AvailabilityType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Enums\PaymentMethodType;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\FinancialAccount;
use App\Models\Inspection;
use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Commercial\AvailabilityService;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Operation\InspectionService;
use App\Services\Stock\StockLedger;
use App\Support\Commercial\QuotationItemClassifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qa3QuantityProduct(string $sku): Product
{
    return Product::query()->create([
        'name' => 'Escora QA3 '.$sku,
        'sku' => $sku,
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'rental_enabled' => true,
        'status' => 'active',
        'sale_price' => 10,
    ]);
}

/**
 * @param  array<string, mixed>  $document
 * @param  array<string, mixed>  $commitment
 */
function qa3Rental(Product $product, array $document, array $commitment = []): CommercialDocument
{
    $rental = CommercialDocument::query()->create(array_merge([
        'type' => 'rental',
        'status' => 'approved',
        'total' => 100,
        'number' => 'QA3-'.Str::upper(Str::random(6)),
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(10)->toDateString(),
    ], $document));

    OperationalCommitment::query()->create(array_merge([
        'commercial_document_id' => $rental->id,
        'product_id' => $product->id,
        'commitment_type' => CommitmentType::Rental,
        'availability_type' => AvailabilityType::Rented,
        'status' => 'active',
        'quantity' => 1,
        'start_date' => $rental->start_date?->toDateString(),
        'end_date' => $rental->end_date?->toDateString(),
    ], $commitment));

    return $rental;
}

test('QA2-COM-022: conversão de orçamento acima do saldo livre é recusada com mensagem e não gera a locação', function () {
    actingAsTenantUser();

    [$quotation, $warehouse] = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qa3QuantityProduct('QA3-CONV');
        StockBalance::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 4, 'reserved_quantity' => 0]);
        $client = Partner::query()->where('is_client', true)->firstOrFail();

        $quotation = CommercialDocument::query()->create([
            'type' => 'quotation', 'status' => 'draft', 'number' => 'ORC-QA3', 'warehouse_id' => $warehouse->id, 'total' => 60,
        ]);
        $quotation->parties()->create(['partner_id' => $client->id, 'role' => 'customer']);
        $quotation->items()->create([
            'product_id' => $product->id, 'description' => $product->name, 'quantity' => 6, 'unit_price' => 10, 'total' => 60, 'commercial_intent' => 'rental',
        ]);

        return [$quotation, $warehouse];
    });

    $this->from(route('commercial.quotations.index'))
        ->post(route('commercial.documents.convert', $quotation), [
            'start_date' => now()->addDays(2)->toDateString(),
            'end_date' => now()->addDays(12)->toDateString(),
            'billing_next_due_date' => now()->addDays(30)->toDateString(),
            'billing_frequency' => '1 month',
            'billing_repeat_mode' => 'forever',
            'invoice_generate_days_before' => 5,
            'generate_first_invoice' => false,
            'payment_method_id' => withTenant(fn () => PaymentMethod::query()->where('active', true)->value('id')),
        ])
        ->assertRedirect(route('commercial.quotations.index'))
        ->assertSessionHasErrors(['convert' => 'Escora QA3 QA3-CONV: Saldo livre no período: 4; pedido: 6. Reduza a quantidade ou escolha outro período ou depósito.']);

    withTenant(function () use ($quotation) {
        expect(CommercialDocument::query()->where('type', 'rental')->where('parent_id', $quotation->id)->exists())->toBeFalse()
            ->and($quotation->fresh()->status->value ?? $quotation->fresh()->status)->toBe('draft');
    });
});

test('QA2-COM-022 / QA2-COM-027: API v1 aplica à locação as mesmas regras da tela (cliente, itens e saldo livre)', function () {
    $user = actingAsTenantUser();
    Passport::actingAs($user);

    [$product, $client, $warehouse] = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qa3QuantityProduct('QA3-API');
        StockBalance::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 4, 'reserved_quantity' => 0]);

        return [$product, Partner::query()->where('is_client', true)->firstOrFail(), $warehouse];
    });

    $before = withTenant(fn () => CommercialDocument::query()->where('type', 'rental')->count());

    $this->postJson('/api/v1/commercial-documents', ['type' => 'rental'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['partner_id' => 'Selecione o cliente.', 'items' => 'Adicione pelo menos um produto.']);

    $payload = fn (float $quantity) => [
        'type' => 'rental',
        'partner_id' => $client->id,
        'warehouse_id' => $warehouse->id,
        'start_date' => now()->addDays(2)->toDateString(),
        'end_date' => now()->addDays(9)->toDateString(),
        'items' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => 10]],
    ];

    $this->postJson('/api/v1/commercial-documents', $payload(5))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.quantity' => 'Saldo livre no período: 4; pedido: 5.']);

    expect(withTenant(fn () => CommercialDocument::query()->where('type', 'rental')->count()))->toBe($before);

    $this->postJson('/api/v1/commercial-documents', $payload(4))->assertCreated();
});

test('QA2-COM-023: cancelar encerra as reservas como cancelled e concluir encerra como completed', function () {
    actingAsTenantUser();

    [$cancelled, $completed] = withTenant(function () {
        $product = qa3QuantityProduct('QA3-ENCERRA');

        return [
            qa3Rental($product, ['status' => 'approved']),
            qa3Rental($product, ['status' => 'active']),
        ];
    });

    $this->post(route('commercial.documents.cancel', $cancelled), ['reason' => 'Cliente desistiu da obra'])
        ->assertSessionHasNoErrors();

    withTenant(fn () => app(RentalStateMachine::class)->transition($completed->fresh(), 'completed'));

    withTenant(function () use ($cancelled, $completed) {
        expect(OperationalCommitment::query()->where('origin_document_id', $cancelled->id)->pluck('status')->all())->toBe(['cancelled'])
            ->and(OperationalCommitment::query()->where('origin_document_id', $completed->id)->pluck('status')->all())->toBe(['completed']);
    });
});

test('QA2-COM-023: Reservas sinaliza a reserva ativa de locação vencida sem envio, sem alterar o status gravado', function () {
    actingAsTenantUser();

    withTenant(function () {
        $product = qa3QuantityProduct('QA3-VENC');
        qa3Rental($product, [
            'status' => 'signed', 'number' => 'QA3-VENCIDA',
            'start_date' => now()->subDays(30)->toDateString(), 'end_date' => now()->subDays(10)->toDateString(),
        ]);
        qa3Rental($product, ['status' => 'approved', 'number' => 'QA3-VIGENTE']);
    });

    $this->get(route('operation.commitments.index', ['search' => 'QA3-V']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('items.data', function ($rows) {
            $flags = collect($rows)->mapWithKeys(fn ($row) => [$row['document']['number'] => [$row['status'], $row['expired_without_shipment']]]);

            return $flags->get('QA3-VENCIDA') === ['active', true] && $flags->get('QA3-VIGENTE') === ['active', false];
        }));
});

test('QA2-COM-024: o que voltou com vistoria pendente fica indisponível ("aguardando vistoria") até a aprovação', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qa3QuantityProduct('QA3-VIST');
        app(StockLedger::class)->getOrCreateBalance($product, $warehouse)->update(['quantity' => 10]);
        $rental = qa3Rental($product, ['status' => 'completed', 'warehouse_id' => $warehouse->id], ['quantity' => 3]);

        $return = ReturnEntry::query()->create([
            'origin_document_id' => $rental->id, 'status' => 'in_inspection', 'warehouse_id' => $warehouse->id, 'number' => 'DEV-QA3',
        ]);
        CommercialDocumentItem::query()->create(['commercial_document_id' => $return->id, 'product_id' => $product->id, 'quantity' => 3, 'condition' => 'damaged']);
        $inspection = Inspection::query()->create(['predecessor_id' => $return->id, 'status' => 'pending']);

        $serialized = Product::query()->create([
            'name' => 'Betoneira QA3', 'sku' => 'QA3-BET', 'control_mode' => ControlMode::Serialized,
            'tracks_stock' => true, 'rental_enabled' => true, 'status' => 'active',
        ]);
        $assets = collect(range(1, 2))->map(fn (int $index) => Asset::query()->create([
            'product_id' => $serialized->id, 'serial_number' => 'QA3-BET-'.$index, 'asset_tag' => 'QA3-BET-'.$index,
            'status' => 'available', 'warehouse_id' => $warehouse->id,
        ]));
        $assetInspection = Inspection::query()->create(['predecessor_id' => $return->id, 'asset_id' => $assets[0]->id, 'status' => 'pending']);

        $service = app(AvailabilityService::class);
        $from = now()->addDay()->toDateString();

        expect($service->check($product->id, $from, $from, $warehouse->id))
            ->toMatchArray(['stock' => 7, 'available_qty' => 7, 'awaiting_inspection' => 3])
            ->and($service->check($serialized->id, $from, $from, $warehouse->id))
            ->toMatchArray(['stock' => 1, 'available_qty' => 1, 'awaiting_inspection' => 1]);

        app(InspectionService::class)->complete($inspection, 'approved');
        app(InspectionService::class)->complete($assetInspection, 'approved');

        expect($service->check($product->id, $from, $from, $warehouse->id)['available_qty'])->toEqual(10)
            ->and($service->check($serialized->id, $from, $from, $warehouse->id)['available_qty'])->toEqual(2);
    });
});

test('QA2-COM-025: cancelar locação exige motivo, grava o motivo e o devolve no painel', function () {
    actingAsTenantUser();

    $rental = withTenant(fn () => qa3Rental(qa3QuantityProduct('QA3-MOTIVO'), ['status' => 'approved']));

    $this->post(route('commercial.documents.cancel', $rental))
        ->assertSessionHasErrors(['reason' => 'Informe o motivo do cancelamento da locação.']);

    $this->post(route('commercial.documents.bulk-cancel'), ['ids' => [$rental->id]])
        ->assertSessionHasErrors('reason');

    $statusOf = fn () => withTenant(fn () => (string) ($rental->fresh()->status?->value ?? $rental->fresh()->status));

    expect($statusOf())->toBe('approved');

    $this->post(route('commercial.documents.cancel', $rental), ['reason' => 'QA2 limpeza'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    withTenant(function () use ($rental) {
        $fresh = $rental->fresh();

        expect($fresh->status?->value ?? $fresh->status)->toBe('cancelled')
            ->and($fresh->metadata['cancellation']['reason'] ?? null)->toBe('QA2 limpeza');
    });

    $this->get(route('commercial.rentals.index', ['_modal' => 'show-rental', '_record' => $rental->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('modalProps.cancellationReason', 'QA2 limpeza'));
});

test('QA2-COM-026: envio antes do início ocupa a disponibilidade desde a data do envio', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = qa3QuantityProduct('QA3-ANTECIPADO');
        $ledger = app(StockLedger::class);
        $ledger->getOrCreateBalance($product, $warehouse)->update(['quantity' => 10]);

        $rental = qa3Rental($product, [
            'status' => 'active', 'warehouse_id' => $warehouse->id,
            'start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(10)->toDateString(),
        ], ['quantity' => 4]);

        Shipment::query()->create([
            'origin_document_id' => $rental->id, 'status' => 'shipped', 'warehouse_id' => $warehouse->id,
            'occurred_at' => now()->subDay(), 'number' => 'ENV-QA3',
        ]);
        $ledger->recordShipmentExit($product, $warehouse, 4, $rental);

        $service = app(AvailabilityService::class);
        $today = now()->toDateString();

        expect($service->check($product->id, $today, $today, $warehouse->id))->toMatchArray(['stock' => 10, 'available_qty' => 6])
            ->and($service->check($product->id, now()->subDays(3)->toDateString(), now()->subDays(2)->toDateString(), $warehouse->id)['available_qty'])->toEqual(10);
    });
});

test('QA2-X-006: conta financeira usa nome legível do código do banco na validação', function () {
    actingAsTenantUser();

    $account = withTenant(fn () => FinancialAccount::query()->firstOrFail());

    $this->put(route('settings.financial-accounts.update', $account), ['name' => $account->name, 'bank_code' => '1234567890123'])
        ->assertSessionHasErrors(['bank_code' => 'O campo código do banco não pode ser superior a 10 caracteres.']);
});

test('QA2-X-008: formas de pagamento de tipo boleto ou outro são editáveis sem trocar o tipo', function () {
    actingAsTenantUser();

    [$other, $slip] = withTenant(fn () => [
        PaymentMethod::query()->create(['name' => 'Cheque QA3', 'type' => 'other', 'active' => true]),
        PaymentMethod::query()->create(['name' => 'Boleto QA3', 'type' => PaymentMethodType::BankSlip->value, 'active' => true]),
    ]);

    foreach ([$other, $slip] as $method) {
        $this->put(route('settings.payment-methods.update', $method), ['name' => $method->name, 'type' => $method->type, 'active' => true])
            ->assertSessionHasNoErrors();
    }

    $this->put(route('settings.payment-methods.update', $other), ['name' => '', 'type' => 'other'])
        ->assertSessionHasErrors(['name' => 'Informe o nome.']);

    $this->put(route('settings.payment-methods.update', $other), ['name' => 'Cheque QA3', 'type' => 'boleto'])
        ->assertSessionHasErrors('type');

    expect(collect(PaymentMethodType::options())->pluck('value')->all())
        ->toBe(['cash', 'pix', 'card', 'bank_slip', 'transfer', 'other']);
});

test('QA2-X-009: resumo da conversão concorda em gênero com o documento gerado', function () {
    actingAsTenantUser();

    withTenant(function () {
        $product = qa3QuantityProduct('QA3-COPY');
        $quotation = CommercialDocument::query()->create(['type' => 'quotation', 'status' => 'draft', 'total' => 10]);
        $quotation->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10, 'commercial_intent' => 'rental']);

        expect(QuotationItemClassifier::preview($quotation->fresh())['summary'])->toBe('Será gerada uma locação.');

        $quotation->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10, 'total' => 10, 'commercial_intent' => 'sale']);

        expect(QuotationItemClassifier::preview($quotation->fresh())['summary'])->toBe('Serão gerados um pedido de venda e uma locação.');
    });
});
