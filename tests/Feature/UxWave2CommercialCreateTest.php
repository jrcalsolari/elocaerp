<?php

use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('create de orçamento sem cliente e itens falha nos campos visíveis', function () {
    actingAsTenantUser();

    $this->from(route('commercial.quotations.index'))
        ->post(route('commercial.quotations.store'), [])
        ->assertRedirect(route('commercial.quotations.index'))
        ->assertSessionHasErrors(['partner_id', 'items']);
});

test('create de locação sem cliente e itens falha nos campos visíveis', function () {
    actingAsTenantUser();

    $this->from(route('commercial.rentals.index'))
        ->post(route('commercial.rentals.store'), [
            'start_date' => now()->toDateString(),
        ])
        ->assertRedirect(route('commercial.rentals.index'))
        ->assertSessionHasErrors(['partner_id', 'items']);
});

test('create de venda sem cliente e itens falha nos campos visíveis', function () {
    actingAsTenantUser();

    $this->from(route('operation.sales.index'))
        ->post(route('operation.sales.store'), [])
        ->assertRedirect(route('operation.sales.index'))
        ->assertSessionHasErrors(['partner_id', 'items']);
});

test('create comercial não envia first partner como default nas props', function () {
    actingAsTenantUser();

    $this->get(route('commercial.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Quotations/Index')
            ->where('documentFormProps.initialPartnerId', null)
            ->has('documentFormProps.partners')
            ->has('documentFormProps.products'));

    $this->get(route('commercial.rentals.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('documentFormProps.initialPartnerId', null));

    $this->get(route('operation.sales.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('createFormProps.initialPartnerId', null));
});

test('create comercial preenche só o parceiro explícito da query', function () {
    $secondClient = withTenant(function () {
        $first = Partner::query()->where('is_client', true)->orderBy('name')->first();

        return Partner::query()
            ->where('is_client', true)
            ->whereKeyNot($first->id)
            ->orderBy('name')
            ->first();
    });

    actingAsTenantUser();

    $this->get(route('commercial.quotations.index', ['partner_id' => $secondClient->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('documentFormProps.initialPartnerId', (string) $secondClient->id));

    $this->get(route('commercial.rentals.index', ['partner_id' => $secondClient->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('documentFormProps.initialPartnerId', (string) $secondClient->id));

    $this->get(route('operation.sales.index', ['partner_id' => $secondClient->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('createFormProps.initialPartnerId', (string) $secondClient->id));
});

test('create de orçamento com cliente e item explícitos persiste', function () {
    [$client, $product] = withTenant(function () {
        return [
            // RN-PAR-05 (QA2-COM-031): documento novo só com cliente ativo.
            Partner::query()->where('is_client', true)->where('status', '!=', 'inactive')->orderBy('name')->skip(1)->first()
                ?? Partner::query()->where('is_client', true)->where('status', '!=', 'inactive')->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    actingAsTenantUser();

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    withTenant(function () use ($client) {
        expect(
            CommercialDocument::query()
                ->where('type', 'quotation')
                ->whereHas('parties', fn ($q) => $q->where('partner_id', $client->id))
                ->exists()
        )->toBeTrue();
    });
});

test('create de orçamento persiste depósito e forma de pagamento para conversão', function () {
    [$client, $product, $warehouse, $paymentMethod] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
            Warehouse::query()->first(),
            PaymentMethod::query()->first(),
        ];
    });

    actingAsTenantUser();

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'warehouse_id' => $warehouse->id,
        'payment_method_id' => $paymentMethod->id,
        'payment_terms' => 'cash',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    withTenant(function () use ($client, $warehouse, $paymentMethod) {
        $quotation = CommercialDocument::query()
            ->where('type', 'quotation')
            ->whereHas('parties', fn ($q) => $q->where('partner_id', $client->id))
            ->latest('created_at')
            ->first();

        expect($quotation)->not->toBeNull()
            ->and($quotation->warehouse_id)->toBe($warehouse->id)
            ->and($quotation->metadata['payment_method_id'] ?? null)->toBe($paymentMethod->id);
    });
});
