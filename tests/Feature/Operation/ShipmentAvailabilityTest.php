<?php

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function shipmentSerializedFixture(): array
{
    return withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();
        $assetType = AssetType::query()->where('key', 'equipment')->first();

        $product = Product::query()->create([
            'sku' => 'SHIP-SER-'.uniqid(),
            'name' => 'Produto seriado envio teste',
            'control_mode' => ControlMode::Serialized,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        $availableAsset = Asset::query()->create([
            'product_id' => $product->id,
            'asset_type_id' => $assetType?->id,
            'serial_number' => 'SHIP-AV-'.uniqid(),
            'status' => AssetStatus::Available->value,
            'warehouse_id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
        ]);

        $withClientAsset = Asset::query()->create([
            'product_id' => $product->id,
            'asset_type_id' => $assetType?->id,
            'serial_number' => 'SHIP-WC-'.uniqid(),
            'status' => AssetStatus::WithClient->value,
            'warehouse_id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
        ]);

        return compact('product', 'warehouse', 'availableAsset', 'withClientAsset');
    });
}

function shipmentQuantityFixture(float $quantity = 5): array
{
    return withTenant(function () use ($quantity) {
        $warehouse = Warehouse::query()->where('active', true)->first();

        $trackedProduct = Product::query()->create([
            'sku' => 'SHIP-QTY-'.uniqid(),
            'name' => 'Produto qty controlado envio',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'rental_enabled' => true,
            'sale_enabled' => true,
            'status' => 'active',
        ]);

        $untrackedProduct = Product::query()->create([
            'sku' => 'SHIP-UNT-'.uniqid(),
            'name' => 'Produto qty sem estoque envio',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $trackedProduct->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => $quantity, 'reserved_quantity' => 0],
        );

        return compact('warehouse', 'trackedProduct', 'untrackedProduct');
    });
}

function shipmentRentalForProduct(Product $product, float $quantity = 10): CommercialDocument
{
    return withTenant(function () use ($product, $quantity) {
        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'number' => 'LOC-SHIP-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 100,
            'total' => 100,
        ]);

        $rental->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_price' => 10,
            'total' => 10 * $quantity,
            'sort_order' => 0,
        ]);

        return $rental->fresh('items');
    });
}

test('envio seriado available transita bem para with_client e grava movimentação', function () {
    ['product' => $product, 'warehouse' => $warehouse, 'availableAsset' => $asset] = shipmentSerializedFixture();
    $rental = shipmentRentalForProduct($product, 1);

    actingAsTenantUser();

    $this->from(route('operation.shipments.index'))
        ->post(route('operation.shipments.store'), [
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'asset_id' => $asset->id,
                'quantity' => 1,
            ]],
        ])
        ->assertRedirect(route('operation.shipments.index'));

    withTenant(function () use ($asset) {
        $asset->refresh();

        expect($asset->status)->toBe(AssetStatus::WithClient->value)
            ->and(Shipment::query()->where('status', 'shipped')->count())->toBeGreaterThan(0)
            ->and(StockMovement::query()->where('asset_id', $asset->id)->where('track', StockMovementTrack::Rental->value)->count())->toBe(1);
    });
});

test('envio seriado recusa bem com cliente', function () {
    ['product' => $product, 'warehouse' => $warehouse, 'withClientAsset' => $asset] = shipmentSerializedFixture();
    $rental = shipmentRentalForProduct($product, 1);

    actingAsTenantUser();

    $this->from(route('operation.shipments.index'))
        ->post(route('operation.shipments.store'), [
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'asset_id' => $asset->id,
                'quantity' => 1,
            ]],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('items');
});

test('envio seriado exige asset_id', function () {
    ['product' => $product, 'warehouse' => $warehouse] = shipmentSerializedFixture();
    $rental = shipmentRentalForProduct($product, 1);

    actingAsTenantUser();

    $this->from(route('operation.shipments.index'))
        ->post(route('operation.shipments.store'), [
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('items.0.asset_id');
});

test('envio quantitativo com estoque baixa saldo e recusa negativo', function () {
    ['warehouse' => $warehouse, 'trackedProduct' => $product] = shipmentQuantityFixture(3);
    $rental = shipmentRentalForProduct($product, 10);

    actingAsTenantUser();

    $this->post(route('operation.shipments.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'scheduled_date' => now()->toDateString(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 2,
        ]],
    ])->assertRedirect(route('operation.shipments.index'));

    withTenant(function () use ($product, $warehouse) {
        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->value('quantity');

        expect((float) $balance)->toBe(1.0)
            ->and(
                StockMovement::query()
                    ->where('product_id', $product->id)
                    ->where('track', StockMovementTrack::Rental->value)
                    ->where('type', StockMovementType::Exit->value)
                    ->count(),
            )->toBe(1);
    });

    $this->from(route('operation.shipments.index'))
        ->post(route('operation.shipments.store'), [
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'scheduled_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
            ]],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('items');
});

test('envio quantitativo sem controle não altera saldo', function () {
    ['warehouse' => $warehouse, 'untrackedProduct' => $product] = shipmentQuantityFixture();
    $rental = shipmentRentalForProduct($product, 99);

    actingAsTenantUser();

    $this->post(route('operation.shipments.store'), [
        'commercial_document_id' => $rental->id,
        'scheduled_date' => now()->toDateString(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 99,
        ]],
    ])->assertRedirect(route('operation.shipments.index'));

    withTenant(function () use ($product, $warehouse) {
        expect(
            StockBalance::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->exists(),
        )->toBeFalse();
    });
});

test('lookup rental não retorna bem com cliente', function () {
    ['product' => $product, 'withClientAsset' => $withClientAsset, 'availableAsset' => $availableAsset] = shipmentSerializedFixture();

    actingAsTenantUser();

    $response = $this->getJson(route('api.lookup.products.assets', $product).'?purpose=rental');

    $response->assertOk();

    $ids = collect($response->json('assets'))->pluck('id')->map(fn ($id) => (string) $id);

    expect($ids)->toContain((string) $availableAsset->id)
        ->and($ids)->not->toContain((string) $withClientAsset->id);
});

test('lookup de bens do envio limita a página e filtra pela série', function () {
    ['product' => $product, 'availableAsset' => $availableAsset] = shipmentSerializedFixture();

    actingAsTenantUser();

    withTenant(function () use ($product, $availableAsset) {
        $warehouseId = $availableAsset->warehouse_id;
        $branchId = $availableAsset->branch_id;
        $typeId = $availableAsset->asset_type_id;

        foreach (range(1, 3) as $index) {
            Asset::query()->create([
                'product_id' => $product->id,
                'asset_type_id' => $typeId,
                'serial_number' => 'SHIP-EXTRA-'.$index.'-'.uniqid(),
                'status' => AssetStatus::Available->value,
                'warehouse_id' => $warehouseId,
                'branch_id' => $branchId,
            ]);
        }
    });

    $limited = $this->getJson(route('api.lookup.products.assets', $product).'?purpose=shipment&limit=2');

    $limited->assertOk();
    expect($limited->json('assets'))->toHaveCount(2);

    $found = $this->getJson(route('api.lookup.products.assets', $product).'?purpose=shipment&limit=20&q='.urlencode($availableAsset->serial_number));

    $found->assertOk();
    expect(collect($found->json('assets'))->pluck('id')->map(fn ($id) => (string) $id)->all())
        ->toBe([(string) $availableAsset->id]);
});

test('locação recusa bem com cliente quando seleção habilitada', function () {
    actingAsTenantUser();

    withTenant(function () {
        app(TenantSettingService::class)->syncRentalAssetSelection([
            'enabled' => true,
            'required' => true,
        ]);
    });

    ['product' => $product, 'withClientAsset' => $asset] = shipmentSerializedFixture();
    $client = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    $this->from(route('commercial.rentals.index'))
        ->post(route('commercial.rentals.store'), [
            'partner_id' => $client->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => 100,
                'asset_ids' => [$asset->id],
            ]],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('items.0.asset_ids.0');
});
