<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\CommercialDocument;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function shipmentCreateUxProduct(): array
{
    return withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $product = Product::query()->create([
            'sku' => 'UX-SHIP-'.uniqid(),
            'name' => 'Produto envio UX',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        return compact('warehouse', 'product');
    });
}

function shipmentCreateUxRental(Product $product, string $status = 'active'): CommercialDocument
{
    return withTenant(function () use ($product, $status) {
        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => $status,
            'number' => 'LOC-UX-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 50,
            'total' => 50,
        ]);

        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 25,
            'total' => 50,
            'sort_order' => 0,
        ]);

        return $rental->fresh('items');
    });
}

test('create de envio sem locação falha no campo commercial_document_id', function () {
    ['warehouse' => $warehouse, 'product' => $product] = shipmentCreateUxProduct();

    actingAsTenantUser();

    $this->from(route('operation.shipments.index'))
        ->post(route('operation.shipments.store'), [
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ])
        ->assertRedirect(route('operation.shipments.index'))
        ->assertSessionHasErrors('commercial_document_id');
});

test('lookup de envio não inclui chamado nem locação não enviável', function () {
    ['product' => $product] = shipmentCreateUxProduct();
    $rental = shipmentCreateUxRental($product);
    $ticket = withTenant(fn () => CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'CH-UX-'.uniqid(),
    ]));
    $draft = shipmentCreateUxRental($product, 'draft');

    actingAsTenantUser();

    $this->get(route('operation.shipments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Shipments/Index')
            ->where('createFormProps.documents', function ($documents) use ($rental, $ticket, $draft) {
                $ids = collect($documents)->pluck('id')->map(fn ($id) => (string) $id);

                return $ids->contains((string) $rental->id)
                    && $ids->doesntContain((string) $ticket->id)
                    && $ids->doesntContain((string) $draft->id)
                    && collect($documents)->every(fn ($doc) => ($doc['type'] ?? null) === 'rental');
            }));

    $lookup = $this->getJson(route('api.lookup.search', [
        'entity' => 'shippableRentals',
        'q' => 'CH',
    ]));

    $lookup->assertOk();

    $lookupIds = collect($lookup->json())->pluck('id')->map(fn ($id) => (string) $id);
    $lookupTypes = collect($lookup->json())->pluck('type');

    expect($lookupIds)->not->toContain((string) $ticket->id)
        ->and($lookupTypes->filter()->every(fn ($type) => $type === 'rental'))->toBeTrue();
});

test('create de envio com chamado falha no campo commercial_document_id', function () {
    ['warehouse' => $warehouse, 'product' => $product] = shipmentCreateUxProduct();
    $ticket = withTenant(fn () => CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'CH-UX-FAIL-'.uniqid(),
    ]));

    actingAsTenantUser();

    $this->from(route('operation.shipments.index'))
        ->postJson(route('operation.shipments.store'), [
            'commercial_document_id' => $ticket->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('commercial_document_id');
});

test('busca de locações enviáveis devolve cliente e saldo pendente', function () {
    ['product' => $product] = shipmentCreateUxProduct();
    $rental = shipmentCreateUxRental($product);
    $ticket = withTenant(fn () => CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'CH-UX-SEARCH-'.uniqid(),
    ]));

    actingAsTenantUser();

    $this->getJson(route('operation.shipments.search-rentals', ['search' => $rental->number]))
        ->assertOk()
        ->assertJsonPath('data.0.id', $rental->id)
        ->assertJsonPath('data.0.pending_quantity', 2);

    $this->getJson(route('operation.shipments.search-rentals', ['search' => $ticket->number]))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->getJson(route('operation.shipments.lookup-rental', ['id' => $rental->id]))
        ->assertOk()
        ->assertJsonPath('found', true)
        ->assertJsonPath('rental.number', $rental->number)
        ->assertJsonPath('rental.items.0.product_id', $product->id)
        ->assertJsonPath('rental.items.0.quantity', 2);
});

test('create de envio com locação válida registra shipped', function () {
    ['warehouse' => $warehouse, 'product' => $product] = shipmentCreateUxProduct();
    $rental = shipmentCreateUxRental($product);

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

    withTenant(function () use ($rental) {
        $shipment = Shipment::query()->where('origin_document_id', $rental->id)->first();

        expect($shipment)->not->toBeNull()
            ->and($shipment->status)->toBe('shipped');
    });
});
