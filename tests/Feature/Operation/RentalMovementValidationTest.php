<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Models\CommercialDocument;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Operation\ReturnService;
use App\Services\Operation\ShipmentService;
use App\Services\Stock\StockLedger;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function rentalMovementProduct(?Warehouse $warehouse = null, float $stock = 10): array
{
    return withTenant(function () use ($warehouse, $stock) {
        $warehouse ??= Warehouse::query()->where('active', true)->firstOrFail();

        $onRental = Product::query()->create([
            'sku' => 'RM-ON-'.uniqid(),
            'name' => 'Produto da locação',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'rental_enabled' => true,
            'sale_enabled' => true,
            'status' => 'active',
        ]);

        $outside = Product::query()->create([
            'sku' => 'RM-OUT-'.uniqid(),
            'name' => 'Produto fora da locação',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $onRental->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => $stock, 'reserved_quantity' => 0],
        );

        return compact('warehouse', 'onRental', 'outside');
    });
}

function rentalWithItem(Product $product, float $quantity = 2): CommercialDocument
{
    return withTenant(function () use ($product, $quantity) {
        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'number' => 'LOC-RM-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 100,
            'total' => 100,
        ]);

        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_price' => 50,
            'total' => 50 * $quantity,
            'sort_order' => 0,
        ]);

        return $rental->fresh('items');
    });
}

function rentalMovementTicket(): CommercialDocument
{
    return withTenant(fn () => CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'CH-RM-'.uniqid(),
        'notes' => 'Chamado para teste de retorno',
    ]));
}

test('lookup de retorno rotula envio com número da locação', function () {
    ['warehouse' => $warehouse, 'onRental' => $product] = rentalMovementProduct();
    $rental = rentalWithItem($product);

    $shipment = withTenant(fn () => app(ShipmentService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'occurred_at' => now(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
        ]],
    ]));

    actingAsTenantUser();

    $this->get(route('operation.rental-returns.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/RentalReturns/Index')
            ->has('createFormProps.rentalSearchTqlSchema'));

    $this->get(route('operation.rental-returns.lookup-rental', ['id' => $rental->id]))
        ->assertOk()
        ->assertJson(fn ($json) => $json
            ->where('found', true)
            ->has('rental.shipments')
            ->where('rental.shipments.0.label', fn ($label) => is_string($label)
                && str_contains($label, $rental->number)
                && ! str_contains($label, (string) $shipment->id))
            ->etc());
});

test('lookup de retorno expõe busca de locações returnáveis', function () {
    ['onRental' => $onRental] = rentalMovementProduct();
    $rental = rentalWithItem($onRental);
    $ticket = rentalMovementTicket();

    actingAsTenantUser();

    $this->get(route('operation.rental-returns.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/RentalReturns/Index')
            ->has('createFormProps.rentalSearchTqlSchema')
            ->has('createFormProps.warehouses'));

    $this->get(route('operation.rental-returns.search-rentals'))
        ->assertOk()
        ->assertJson(fn ($json) => $json
            ->has('data')
            ->etc());
});

test('lookup de envio lista somente locações', function () {
    ['onRental' => $onRental] = rentalMovementProduct();
    $rental = rentalWithItem($onRental);
    $ticket = rentalMovementTicket();
    $draft = withTenant(function () use ($onRental) {
        $doc = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'draft',
            'number' => 'LOC-DRAFT-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 10,
            'total' => 10,
        ]);
        $doc->items()->create([
            'product_id' => $onRental->id,
            'quantity' => 1,
            'unit_price' => 10,
            'total' => 10,
            'sort_order' => 0,
        ]);

        return $doc;
    });
    $cancelled = withTenant(function () use ($onRental) {
        $doc = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'cancelled',
            'number' => 'LOC-CANC-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 10,
            'total' => 10,
        ]);
        $doc->items()->create([
            'product_id' => $onRental->id,
            'quantity' => 1,
            'unit_price' => 10,
            'total' => 10,
            'sort_order' => 0,
        ]);

        return $doc;
    });

    actingAsTenantUser();

    $this->get(route('operation.shipments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Shipments/Index')
            ->has('createFormProps.documents')
            ->where('createFormProps.documents', function ($documents) use ($rental, $ticket, $draft, $cancelled) {
                $ids = collect($documents)->pluck('id')->map(fn ($id) => (string) $id);

                return $ids->contains((string) $rental->id)
                    && $ids->doesntContain((string) $ticket->id)
                    && $ids->doesntContain((string) $draft->id)
                    && $ids->doesntContain((string) $cancelled->id)
                    && collect($documents)->every(fn ($doc) => ($doc['type'] ?? null) === 'rental');
            }));
});

test('retorno com locação é registrado', function () {
    ['warehouse' => $warehouse, 'onRental' => $product] = rentalMovementProduct();
    $rental = rentalWithItem($product);

    withTenant(fn () => app(ShipmentService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'occurred_at' => now(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
        ]],
    ]));

    actingAsTenantUser();

    $this->post(route('operation.rental-returns.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'returned_at' => now()->toDateString(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'condition' => 'good',
        ]],
    ])->assertRedirect(route('operation.rental-returns.index'));

    withTenant(function () use ($rental) {
        expect(
            ReturnEntry::query()
                ->where('origin_document_id', $rental->id)
                ->exists(),
        )->toBeTrue();
    });
});

test('retorno com chamado deve 422', function () {
    ['onRental' => $product] = rentalMovementProduct();
    $ticket = rentalMovementTicket();

    actingAsTenantUser();

    $this->from(route('operation.rental-returns.index'))
        ->postJson(route('operation.rental-returns.store'), [
            'commercial_document_id' => $ticket->id,
            'returned_at' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('commercial_document_id');
});

test('ReturnService recusa documento que não é locação', function () {
    ['onRental' => $product] = rentalMovementProduct();
    $ticket = rentalMovementTicket();

    withTenant(function () use ($product, $ticket) {
        expect(fn () => app(ReturnService::class)->create([
            'commercial_document_id' => $ticket->id,
            'occurred_at' => now(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ]))->toThrow(ValidationException::class);
    });
});

test('envio de item da locação é registrado', function () {
    ['warehouse' => $warehouse, 'onRental' => $product] = rentalMovementProduct();
    $rental = rentalWithItem($product, 2);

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
        expect(
            Shipment::query()->where('origin_document_id', $rental->id)->exists(),
        )->toBeTrue();
    });
});

test('envio de item fora da locação deve 422', function () {
    ['warehouse' => $warehouse, 'onRental' => $onRental, 'outside' => $outside] = rentalMovementProduct();
    $rental = rentalWithItem($onRental);

    actingAsTenantUser();

    $this->from(route('operation.shipments.index'))
        ->postJson(route('operation.shipments.store'), [
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $outside->id,
                'quantity' => 1,
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.product_id');
});

test('envio recusa quantidade acima do saldo da locação', function () {
    ['warehouse' => $warehouse, 'onRental' => $product] = rentalMovementProduct();
    $rental = rentalWithItem($product, 1);

    actingAsTenantUser();

    $this->from(route('operation.shipments.index'))
        ->postJson(route('operation.shipments.store'), [
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 3,
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.quantity');
});

test('saída de envio grava track de locação', function () {
    ['warehouse' => $warehouse, 'onRental' => $product] = rentalMovementProduct();

    withTenant(function () use ($warehouse, $product) {
        $movement = app(StockLedger::class)->recordShipmentExit(
            $product,
            $warehouse,
            2,
            null,
            'Saída por envio',
        );

        expect($movement->track)->toBe(StockMovementTrack::Rental)
            ->and($movement->type)->toBe(StockMovementType::Exit)
            ->and((float) $movement->quantity)->toBe(-2.0);
    });
});

test('show de envio inclui shipped_at a partir de occurred_at', function () {
    ['warehouse' => $warehouse, 'onRental' => $product] = rentalMovementProduct();
    $rental = rentalWithItem($product);

    $shipment = withTenant(fn () => app(ShipmentService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'occurred_at' => now(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
        ]],
    ]));

    actingAsTenantUser();

    $this->get(route('operation.shipments.index', [
        '_modal' => 'show',
        '_record' => $shipment->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->has('modalProps.record.shipped_at')
        ->where('modalProps.record.shipped_at', fn ($value) => filled($value)));
});

test('TQL Enviado em filtra por occurred_at', function () {
    ['warehouse' => $warehouse, 'onRental' => $product] = rentalMovementProduct();
    $rental = rentalWithItem($product, 4);

    $matchDate = now()->toDateString();
    $otherDate = now()->subDays(10)->toDateString();

    $matched = withTenant(fn () => app(ShipmentService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'occurred_at' => $matchDate.' 12:00:00',
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
        ]],
    ]));

    $other = withTenant(fn () => app(ShipmentService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'occurred_at' => $otherDate.' 12:00:00',
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
        ]],
    ]));

    actingAsTenantUser();

    $this->get(route('operation.shipments.index', [
        'tql' => "shipped_at >= \"{$matchDate}\"",
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->has('items.data')
        ->where('items.data', function ($rows) use ($matched, $other) {
            $ids = collect($rows)->pluck('id')->map(fn ($id) => (string) $id);

            return $ids->contains((string) $matched->id)
                && $ids->doesntContain((string) $other->id);
        }));
});

test('retorno recusa condição que a tela não oferece em vez de tratar o item como bom', function () {
    ['onRental' => $product, 'warehouse' => $warehouse] = rentalMovementProduct();
    $rental = rentalWithItem($product);

    actingAsTenantUser();

    $this->from(route('operation.rental-returns.index'))
        ->post(route('operation.rental-returns.store'), [
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'condition' => 'avariado']],
        ])
        ->assertSessionHasErrors('items.0.condition');
});
