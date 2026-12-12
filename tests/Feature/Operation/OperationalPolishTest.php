<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\CommercialDocument;
use App\Models\Product;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function operationalPolishProduct(): array
{
    return withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = Product::query()->create([
            'sku' => 'OP-POLISH-'.uniqid(),
            'name' => 'Produto polish operacional',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'number' => 'LOC-POLISH-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 50,
            'total' => 50,
        ]);

        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 50,
            'total' => 50,
            'sort_order' => 0,
        ]);

        return compact('warehouse', 'product', 'rental');
    });
}

test('deep-link _modal=create devolve props de novo retorno', function () {
    actingAsTenantUser();

    $this->get(route('operation.rental-returns.index', ['_modal' => 'create']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/RentalReturns/Index')
            ->has('createFormProps.rentalSearchTqlSchema')
            ->has('createFormProps.warehouses')
            ->has('modalProps.rentalSearchTqlSchema')
            ->has('modalProps.warehouses')
            ->where('createFormProps.rentalSearchTqlSchema.values.status', function ($values) {
                $ids = collect($values)->pluck('id');

                return $ids->contains('reserved')
                    && $ids->contains('draft')
                    && collect($values)->firstWhere('id', 'draft')['name'] === 'Em aberto';
            }));
});

test('deep-link _modal=create devolve props de novo envio', function () {
    actingAsTenantUser();

    $this->get(route('operation.shipments.index', ['_modal' => 'create']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Shipments/Index')
            ->has('createFormProps.documents')
            ->has('createFormProps.products')
            ->has('modalProps.documents')
            ->has('modalProps.products'));
});

test('create comercial com _modal=rental continua devolvendo documentFormProps', function () {
    actingAsTenantUser();

    $this->get(route('commercial.rentals.index', ['_modal' => 'rental']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Rentals/Index')
            ->has('documentFormProps.partners')
            ->has('documentFormProps.products'));
});

test('create comercial com _modal=quotation continua devolvendo documentFormProps', function () {
    actingAsTenantUser();

    $this->get(route('commercial.quotations.index', ['_modal' => 'quotation']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Quotations/Index')
            ->has('documentFormProps.partners')
            ->has('documentFormProps.products'));
});

test('store de envio dispara flash de sucesso', function () {
    ['warehouse' => $warehouse, 'product' => $product, 'rental' => $rental] = operationalPolishProduct();

    actingAsTenantUser();

    $this->post(route('operation.shipments.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'scheduled_date' => now()->toDateString(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
        ]],
    ])
        ->assertRedirect(route('operation.shipments.index'))
        ->assertSessionHas('success', 'Envio registrado.');
});

test('lookup de produto formata SKU com espaço (OP-017)', function () {
    $product = withTenant(fn () => Product::query()->create([
        'sku' => 'MP-001-UX',
        'name' => 'Martelo pneumático',
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'rental_enabled' => true,
        'sale_enabled' => true,
        'status' => 'active',
    ]));

    actingAsTenantUser();

    $response = $this->getJson(route('api.lookup.search', [
        'entity' => 'products',
        'q' => 'Martelo pneumático',
    ]));

    $response->assertOk();

    $row = collect($response->json())->firstWhere('id', $product->id);

    expect($row)->not->toBeNull()
        ->and($row['label'])->toBe('Martelo pneumático (MP-001-UX)')
        ->and($row['label'])->not->toContain('Martelo pneumático(MP');
});

test('store de retorno dispara flash de sucesso', function () {
    ['warehouse' => $warehouse, 'product' => $product, 'rental' => $rental] = operationalPolishProduct();

    actingAsTenantUser();

    $this->post(route('operation.shipments.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'scheduled_date' => now()->toDateString(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
        ]],
    ])->assertRedirect(route('operation.shipments.index'));

    $this->post(route('operation.rental-returns.store'), [
        'commercial_document_id' => $rental->id,
        'returned_at' => now()->toDateString(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'condition' => 'good',
        ]],
    ])
        ->assertRedirect(route('operation.rental-returns.index'))
        ->assertSessionHas('success', 'Retorno registrado.');
});
