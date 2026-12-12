<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Inspection;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('onda 3: usuário autenticado pode listar envios', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.shipments.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Operation/Shipments/Index')
        ->where('tqlSchema.values.status', function ($values) {
            $ids = collect($values)->pluck('id');

            return $ids->contains('in_transit')
                && $ids->contains('delivered')
                && $ids->contains('draft')
                && $ids->contains('completed');
        }));
});

test('envio lista a transportadora vinculada ao documento', function () {
    actingAsTenantUser();

    $shipmentId = withTenant(function () {
        $carrier = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Transportes Onda 3',
            'is_carrier' => true,
            'status' => 'active',
        ]);

        $shipment = Shipment::query()->create([
            'status' => 'pending',
            'subtotal' => 0,
            'discount' => 0,
            'freight_amount' => 0,
            'total' => 0,
        ]);
        $shipment->syncCarrier($carrier->id);

        return $shipment->id;
    });

    $this->get(route('operation.shipments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('items.data', function ($rows) use ($shipmentId) {
            $row = collect($rows)->firstWhere('id', $shipmentId);

            return ($row['carrier']['name'] ?? null) === 'Transportes Onda 3';
        }));
});

test('onda 3: usuário autenticado pode criar envio', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'product' => $product, 'rental' => $rental] = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();

        $product = Product::query()->create([
            'sku' => 'W3-SHIP-'.uniqid(),
            'name' => 'Produto envio onda 3',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'number' => 'LOC-W3-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 100,
            'total' => 100,
        ]);

        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100,
            'total' => 100,
            'sort_order' => 0,
        ]);

        return compact('warehouse', 'product', 'rental');
    });

    $response = $this->post(route('operation.shipments.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'scheduled_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ]);

    $response->assertRedirect(route('operation.shipments.index'));
    withTenant(fn () => expect(Shipment::query()->count())->toBeGreaterThan(0));
});

test('onda 3: usuário autenticado pode listar retornos de locação', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.rental-returns.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Operation/RentalReturns/Index'));
});

test('onda 3: usuário autenticado pode criar retorno de locação', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'product' => $product, 'rental' => $rental] = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();

        $product = Product::query()->create([
            'sku' => 'W3-RET-'.uniqid(),
            'name' => 'Produto retorno onda 3',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'number' => 'LOC-RET-W3-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 100,
            'total' => 100,
        ]);

        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 100,
            'total' => 100,
            'sort_order' => 0,
        ]);

        return compact('warehouse', 'product', 'rental');
    });

    $this->post(route('operation.shipments.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'scheduled_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ])->assertRedirect(route('operation.shipments.index'));

    $response = $this->post(route('operation.rental-returns.store'), [
        'commercial_document_id' => $rental->id,
        'returned_at' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ]);

    $response->assertRedirect(route('operation.rental-returns.index'));
    withTenant(fn () => expect(ReturnEntry::query()->count())->toBeGreaterThan(0));
});

test('onda 3: usuário autenticado pode listar trocas e devoluções de venda', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.returns.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Operation/Returns/Index'));
});

test('onda 3: usuário autenticado pode listar vendas', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.sales.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Operation/Sales/Index'));
});

test('onda 3: usuário autenticado pode criar venda', function () {
    actingAsTenantUser();

    ['product' => $product, 'warehouse' => $warehouse] = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();

        $product = Product::query()->create([
            'sku' => 'W3-SALE-'.uniqid(),
            'name' => 'Produto venda onda 3',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 100,
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 5, 'reserved_quantity' => 0],
        );

        return compact('product', 'warehouse');
    });

    $client = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    $response = $this->post(route('operation.sales.store'), [
        'issue_date' => now()->toDateString(),
        'warehouse_id' => $warehouse->id,
        'partner_id' => $client->id,
        'discount' => null,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100],
        ],
    ]);

    $response->assertRedirect(route('operation.sales.index'));
    withTenant(function () use ($product) {
        $sale = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->whereHas('items', fn ($query) => $query->where('product_id', $product->id))
            ->first();

        expect($sale)->not->toBeNull()
            ->and((float) $sale->discount)->toBe(0.0)
            ->and((float) $sale->subtotal)->toBe(100.0)
            ->and((float) $sale->total)->toBe(100.0)
            ->and((float) $sale->items->first()->total)->toBe(100.0);
    });
});

test('onda 3: usuário autenticado pode listar compras', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.purchases.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Operation/Purchases/Index'));
});

test('onda 3: usuário autenticado pode criar compra', function () {
    actingAsTenantUser();

    ['warehouse' => $warehouse, 'supplier' => $supplier, 'product' => $product] = withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $supplier = Partner::query()->create([
            'name' => 'Fornecedor onda 3',
            'type' => 'pj',
            'is_supplier' => true,
        ]);
        $product = Product::query()->create([
            'sku' => 'W3-PUR-'.uniqid(),
            'name' => 'Produto compra onda 3',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'cost_price' => 50,
        ]);

        return compact('warehouse', 'supplier', 'product');
    });

    $response = $this->post(route('operation.purchases.store'), [
        'warehouse_id' => $warehouse->id,
        'partner_id' => $supplier->id,
        'status' => 'draft',
        'issue_date' => now()->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50],
        ],
    ]);

    $response->assertRedirect(route('operation.purchases.index'));
    withTenant(fn () => expect(
        CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->count()
    )->toBeGreaterThan(0));
});

test('onda 3: usuário autenticado pode listar vistorias', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.inspections.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Operation/Inspections/Index'));
});

test('onda 3: usuário autenticado pode criar vistoria', function () {
    actingAsTenantUser();

    $asset = withTenant(fn () => Asset::query()->first());

    $response = $this->post(route('operation.inspections.store'), [
        'asset_id' => $asset->id,
        'inspected_at' => now()->toDateString(),
        'notes' => 'Laudo de teste',
    ]);

    $response->assertRedirect(route('operation.inspections.index'));
    withTenant(fn () => expect(Inspection::query()->count())->toBeGreaterThan(0));
});

test('onda 3: usuário pode atualizar e excluir vistoria', function () {
    actingAsTenantUser();

    $asset = withTenant(fn () => Asset::query()->first());

    $inspection = withTenant(fn () => Inspection::query()->create([
        'asset_id' => $asset->id,
        'status' => 'pending',
        'inspected_at' => now(),
        'notes' => 'Original',
    ]));

    $this->put(route('operation.inspections.update', $inspection), [
        'asset_id' => $asset->id,
        'status' => 'approved',
        'notes' => 'Atualizado',
    ])->assertRedirect();

    withTenant(fn () => expect($inspection->fresh()->status)->toBe('approved'));

    $this->delete(route('operation.inspections.destroy', $inspection))->assertRedirect();

    withTenant(fn () => expect(Inspection::query()->whereKey($inspection->id)->exists())->toBeFalse());
});

test('onda 3: usuário autenticado pode listar ordens de serviço', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.service-orders.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Operation/ServiceOrders/Index'));
});

test('onda 3: usuário autenticado pode criar ordem de serviço', function () {
    actingAsTenantUser();

    [$partner, $serviceProduct] = withTenant(function () {
        $partner = Partner::query()->where('is_client', true)->first();
        $serviceProduct = Product::query()->create([
            'sku' => 'W3-OS-'.uniqid(),
            'name' => 'Serviço O.S. onda 3',
            'is_service' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 75,
        ]);

        return [$partner, $serviceProduct];
    });

    $response = $this->post(route('operation.service-orders.store'), [
        'partner_id' => $partner->id,
        'equipments' => [[
            'name' => 'Equipamento teste',
            'defects' => 'Reparo de teste',
        ]],
        'items' => [[
            'product_id' => $serviceProduct->id,
            'quantity' => 1,
            'unit_price' => 75,
            'is_service' => true,
        ]],
    ]);

    $response->assertRedirect(route('operation.service-orders.index'));
    withTenant(fn () => expect(CommercialDocument::query()->where('type', 'service_order')->count())->toBeGreaterThan(0));
});
