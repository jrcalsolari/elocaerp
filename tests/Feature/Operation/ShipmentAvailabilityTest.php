<?php

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CommercialDocument;
use App\Models\Inspection;
use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Operation\InspectionService;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;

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
        ->assertSessionHasErrors(['items.0.asset_id' => 'O bem precisa estar disponível (ou reservado para esta locação) para ser enviado.']);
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

test('envio seriado recusa mais de uma unidade na mesma linha do bem', function () {
    ['product' => $product, 'warehouse' => $warehouse, 'availableAsset' => $asset] = shipmentSerializedFixture();
    $rental = shipmentRentalForProduct($product, 2);

    actingAsTenantUser();

    $this->from(route('operation.shipments.index'))
        ->post(route('operation.shipments.store'), [
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'items' => [['product_id' => $product->id, 'asset_id' => $asset->id, 'quantity' => 2]],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors(['items.0.quantity' => 'Bem seriado sai um por linha: use quantidade 1 e uma linha para cada bem.']);
});

test('retorno de item seriado sem o bem diz quais bens estão com o cliente', function () {
    ['product' => $product, 'warehouse' => $warehouse, 'availableAsset' => $asset] = shipmentSerializedFixture();
    $rental = shipmentRentalForProduct($product, 1);

    actingAsTenantUser();

    $this->post(route('operation.shipments.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'items' => [['product_id' => $product->id, 'asset_id' => $asset->id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();

    $this->from(route('operation.rental-returns.index'))
        ->post(route('operation.rental-returns.store'), [
            'commercial_document_id' => $rental->id,
            'warehouse_id' => $warehouse->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'condition' => 'good']],
        ])
        ->assertSessionHasErrors(['items.0.asset_id' => 'Item seriado: informe o bem devolvido (um por linha). Com o cliente: '.$asset->serial_number.'.']);
});

test('bem devolvido com avaria abre vistoria ligada ao retorno e a aprovação devolve o bem ao estoque com entrada no razão', function () {
    ['product' => $product, 'warehouse' => $warehouse, 'availableAsset' => $asset] = shipmentSerializedFixture();
    $rental = shipmentRentalForProduct($product, 1);

    actingAsTenantUser();

    $this->post(route('operation.shipments.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'items' => [['product_id' => $product->id, 'asset_id' => $asset->id, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();
    $this->post(route('operation.rental-returns.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'items' => [['product_id' => $product->id, 'asset_id' => $asset->id, 'quantity' => 1, 'condition' => 'damaged']],
    ])->assertSessionHasNoErrors();

    $inspection = withTenant(fn () => Inspection::query()->where('asset_id', $asset->id)->sole());
    $return = withTenant(fn () => ReturnEntry::query()->where('origin_document_id', $rental->id)->sole());

    $this->put(route('operation.inspections.update', $inspection), ['status' => 'approved'])->assertSessionHasNoErrors();

    withTenant(function () use ($inspection, $return, $asset) {
        expect($inspection->predecessor_id)->toBe($return->id)
            ->and($asset->fresh()->status)->toBe(AssetStatus::Available->value)
            ->and(StockMovement::query()->where('asset_id', $asset->id)->where('type', 'entry')->where('reference_id', $return->id)->exists())->toBeTrue()
            ->and($return->fresh()->status)->toBe('received');
    });
});

test('não abre segunda vistoria para o mesmo bem com uma ainda em aberto no retorno', function () {
    ['availableAsset' => $asset] = shipmentSerializedFixture();

    withTenant(function () use ($asset) {
        app(InspectionService::class)->create(['asset_id' => $asset->id]);

        expect(fn () => app(InspectionService::class)->create(['asset_id' => $asset->id]))
            ->toThrow(ValidationException::class);
    });
});

test('no retorno com um bem avariado o bem devolvido em bom estado volta disponível', function () {
    ['product' => $product, 'warehouse' => $warehouse, 'availableAsset' => $goodAsset] = shipmentSerializedFixture();
    $damagedAsset = withTenant(fn () => Asset::query()->create([
        'product_id' => $product->id,
        'asset_type_id' => $goodAsset->asset_type_id,
        'serial_number' => 'SHIP-DMG-'.uniqid(),
        'status' => AssetStatus::Available->value,
        'warehouse_id' => $warehouse->id,
        'branch_id' => $warehouse->branch_id,
    ]));
    $rental = shipmentRentalForProduct($product, 2);

    actingAsTenantUser();

    $this->post(route('operation.shipments.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'items' => [
            ['product_id' => $product->id, 'asset_id' => $goodAsset->id, 'quantity' => 1],
            ['product_id' => $product->id, 'asset_id' => $damagedAsset->id, 'quantity' => 1],
        ],
    ])->assertSessionHasNoErrors();
    $this->post(route('operation.rental-returns.store'), [
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'items' => [
            ['product_id' => $product->id, 'asset_id' => $goodAsset->id, 'quantity' => 1, 'condition' => 'good'],
            ['product_id' => $product->id, 'asset_id' => $damagedAsset->id, 'quantity' => 1, 'condition' => 'damaged'],
        ],
    ])->assertSessionHasNoErrors();

    withTenant(function () use ($goodAsset, $damagedAsset) {
        expect($goodAsset->fresh()->status)->toBe(AssetStatus::Available->value)
            ->and($damagedAsset->fresh()->status)->toBe(AssetStatus::Maintenance->value)
            ->and(Inspection::query()->where('asset_id', $goodAsset->id)->exists())->toBeFalse()
            ->and(Inspection::query()->where('asset_id', $damagedAsset->id)->exists())->toBeTrue();
    });
});

function shipmentRentalCommitment(CommercialDocument $rental, Product $product, float $quantity): OperationalCommitment
{
    return withTenant(fn () => OperationalCommitment::query()->create([
        'commercial_document_id' => $rental->id,
        'product_id' => $product->id,
        'quantity' => $quantity,
        'start_date' => $rental->start_date,
        'end_date' => $rental->end_date,
        'status' => 'active',
    ]));
}

test('devolução completa conclui o contrato e libera as reservas dele', function () {
    ['warehouse' => $warehouse, 'trackedProduct' => $product] = shipmentQuantityFixture(10);
    $rental = shipmentRentalForProduct($product, 4);
    $commitment = shipmentRentalCommitment($rental, $product, 4);

    actingAsTenantUser();

    $items = [['product_id' => $product->id, 'quantity' => 4]];
    $this->post(route('operation.shipments.store'), ['commercial_document_id' => $rental->id, 'warehouse_id' => $warehouse->id, 'items' => $items])->assertSessionHasNoErrors();
    $this->post(route('operation.rental-returns.store'), ['commercial_document_id' => $rental->id, 'warehouse_id' => $warehouse->id, 'items' => $items])->assertSessionHasNoErrors();

    withTenant(function () use ($rental, $commitment) {
        expect($rental->fresh()->status->value ?? $rental->fresh()->status)->toBe('completed')
            ->and($commitment->fresh()->status)->toBe('completed');
    });
});

test('contrato cancelado cancela as reservas dele', function () {
    ['trackedProduct' => $product] = shipmentQuantityFixture(10);
    $rental = shipmentRentalForProduct($product, 2);
    $commitment = shipmentRentalCommitment($rental, $product, 2);

    actingAsTenantUser();

    withTenant(function () use ($rental, $commitment) {
        $rental->update(['status' => 'approved']);
        app(RentalStateMachine::class)->transition($rental->fresh(), 'cancelled');

        expect($commitment->fresh()->status)->toBe('cancelled');
    });
});
