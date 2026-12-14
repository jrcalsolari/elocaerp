<?php

use App\Enums\AssetStatus;
use App\Enums\ControlMode;
use App\Enums\StockMovementTrack;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Stock\StockLedger;
use App\Services\Stock\StockPositionService;
use App\Support\ProductStockRules;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function hybridProductFixture(): array
{
    return withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();
        $targetWarehouse = Warehouse::query()
            ->where('active', true)
            ->where('id', '!=', $warehouse->id)
            ->first();

        if ($targetWarehouse === null) {
            $targetWarehouse = Warehouse::query()->create([
                'name' => 'Depósito transferência teste',
                'code' => 'TRF-'.substr(uniqid(), -4),
                'branch_id' => $warehouse->branch_id,
                'active' => true,
            ]);
        }

        $assetType = AssetType::query()->where('key', 'equipment')->first();

        $product = Product::query()->create([
            'sku' => 'HYB-TEST-'.uniqid(),
            'name' => 'Produto híbrido teste',
            'control_mode' => ControlMode::Serialized,
            'rental_enabled' => true,
            'sale_enabled' => true,
            'status' => 'active',
            'sale_price' => 100,
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 10, 'reserved_quantity' => 0],
        );

        $assets = collect(range(1, 5))->map(fn (int $i) => Asset::query()->create([
            'product_id' => $product->id,
            'asset_type_id' => $assetType?->id,
            'serial_number' => "HYB-SN-{$i}-".uniqid(),
            'asset_tag' => "HYB-PAT-{$i}",
            'status' => AssetStatus::Available->value,
            'warehouse_id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
        ]));

        return compact('product', 'warehouse', 'targetWarehouse', 'assets');
    });
}

test('produto híbrido expõe pools separados de venda e locação', function () {
    ['product' => $product, 'warehouse' => $warehouse] = hybridProductFixture();

    withTenant(function () use ($product, $warehouse) {
        expect(ProductStockRules::isHybrid($product))->toBeTrue();

        $positions = app(StockPositionService::class)->positionForProduct($product, $warehouse->id);

        expect($positions['kind'])->toBe('hybrid')
            ->and($positions['sale']['available'])->toBe(10.0)
            ->and($positions['rental']['available'])->toBe(5);
    });
});

test('venda do saldo de venda reserva no rascunho sem movimentar estoque nem a frota', function () {
    ['product' => $product, 'warehouse' => $warehouse, 'assets' => $assets] = hybridProductFixture();
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    actingAsTenantUser();

    $response = $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 100,
            'total' => 200,
        ]],
    ]);

    $response->assertRedirect();

    withTenant(function () use ($product, $warehouse, $assets) {
        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();

        expect((float) $balance->quantity)->toBe(10.0)
            ->and((float) $balance->reserved_quantity)->toBe(2.0)
            ->and(Asset::query()->whereIn('id', $assets->pluck('id'))->where('status', AssetStatus::Available->value)->count())->toBe(5)
            ->and(StockMovement::query()->where('product_id', $product->id)->where('track', StockMovementTrack::Sale->value)->exists())->toBeFalse();
    });
});

test('venda serializada além do saldo reserva o disponível e registra a falta sem baixar estoque', function () {
    ['product' => $product, 'warehouse' => $warehouse] = hybridProductFixture();
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 11,
            'unit_price' => 100,
        ]],
    ])->assertSessionHasNoErrors();

    withTenant(function () use ($product, $warehouse) {
        $item = CommercialDocument::query()->whereHas('items', fn ($query) => $query->where('product_id', $product->id))->firstOrFail()->items()->firstOrFail();
        $balance = StockBalance::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->firstOrFail();

        expect((float) $item->reserved_quantity)->toBe(10.0)
            ->and((float) $item->shortage_quantity)->toBe(1.0)
            ->and((float) $balance->quantity)->toBe(10.0);
    });
});

test('venda de bem da frota exige status available e grava exit rental', function () {
    ['product' => $product, 'warehouse' => $warehouse, 'assets' => $assets] = hybridProductFixture();
    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());
    $asset = $assets->first();

    actingAsTenantUser();

    $this->post(route('operation.sales.store'), [
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
        'partner_id' => $partner->id,
        'items' => [[
            'product_id' => $product->id,
            'asset_id' => $asset->id,
            'quantity' => 1,
            'unit_price' => 5000,
            'total' => 5000,
        ]],
    ])->assertRedirect();

    // QA2-COM-044 (RN-PRD-07): no rascunho o bem só é validado; vira vendido na aprovação.
    $sale = withTenant(function () use ($asset) {
        expect($asset->fresh()->status)->toBe(AssetStatus::Available->value);

        return CommercialDocument::query()->where('type', 'sale')->latest()->firstOrFail();
    });

    $this->post(route('operation.sales.transition', $sale), ['status' => 'approved'])->assertSessionHasNoErrors();

    withTenant(function () use ($asset) {
        $asset->refresh();
        expect($asset->status)->toBe(AssetStatus::Sold->value)
            ->and($asset->sold_at)->not->toBeNull()
            ->and(StockMovement::query()->where('asset_id', $asset->id)->where('track', StockMovementTrack::Rental->value)->count())->toBe(1);
    });
});

test('bem com cliente não pode ser transferido', function () {
    ['product' => $product, 'assets' => $assets, 'targetWarehouse' => $targetWarehouse] = hybridProductFixture();
    $asset = $assets->first();

    withTenant(fn () => $asset->update(['status' => AssetStatus::WithClient->value]));

    actingAsTenantUser();

    $this->from(route('products.edit', ['product' => $product, 'tab' => 'bens']))
        ->post(route('products.assets.transfer', [$product, $asset]), [
            'to_warehouse_id' => $targetWarehouse->id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('to_warehouse_id');
});

test('depósito do bem fica bloqueado após primeira movimentação', function () {
    ['product' => $product, 'assets' => $assets, 'warehouse' => $warehouse, 'targetWarehouse' => $targetWarehouse] = hybridProductFixture();
    $asset = $assets->first();

    withTenant(function () use ($asset, $targetWarehouse) {
        app(StockLedger::class)->transferAsset($asset, $targetWarehouse);
    });

    actingAsTenantUser();

    $this->from(route('products.edit', ['product' => $product, 'tab' => 'bens']))
        ->put(route('products.assets.update', [$product, $asset->fresh()]), [
            'asset_type_id' => $asset->asset_type_id,
            'serial_number' => $asset->serial_number,
            'warehouse_id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('warehouse_id');
});

test('transferência de bem available atualiza local e grava par de movimentações', function () {
    ['product' => $product, 'assets' => $assets, 'targetWarehouse' => $targetWarehouse] = hybridProductFixture();
    $asset = $assets->first();

    actingAsTenantUser();

    $this->post(route('products.assets.transfer', [$product, $asset]), [
        'to_warehouse_id' => $targetWarehouse->id,
        'to_branch_id' => $targetWarehouse->branch_id,
    ])->assertRedirect();

    withTenant(function () use ($asset, $targetWarehouse) {
        $asset->refresh();
        expect($asset->warehouse_id)->toBe($targetWarehouse->id)
            ->and(StockMovement::query()->where('asset_id', $asset->id)->where('track', StockMovementTrack::Rental->value)->count())->toBe(2);
    });
});

test('cadastro de bem exige tipo de bem', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());

    $this->from(route('products.edit', ['product' => $product, 'tab' => 'bens']))
        ->post(route('products.assets.store', $product), [
            'serial_number' => 'NO-TYPE-'.uniqid(),
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('asset_type_id');
});

test('ajuste e transferência quantitativa recusados em produto só locação', function () {
    ['warehouse' => $warehouse, 'targetWarehouse' => $targetWarehouse] = hybridProductFixture();

    $product = withTenant(function () {
        return Product::query()->create([
            'sku' => 'RENT-ONLY-'.uniqid(),
            'name' => 'Produto só locação',
            'control_mode' => ControlMode::Serialized,
            'rental_enabled' => true,
            'sale_enabled' => false,
            'status' => 'active',
            'sale_price' => 100,
        ]);
    });

    $ledger = app(StockLedger::class);

    expect(fn () => $ledger->adjustSale($product, $warehouse, 1))
        ->toThrow(InvalidArgumentException::class, 'estoque quantitativo de venda');

    expect(fn () => $ledger->transferSaleQuantity($product, $warehouse, $targetWarehouse, 1))
        ->toThrow(InvalidArgumentException::class, 'estoque quantitativo de venda');
});
