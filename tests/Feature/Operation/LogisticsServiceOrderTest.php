<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\ServiceOrderMaintenanceType;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Operation\LogisticsServiceOrderGenerator;
use App\Services\Operation\ReturnService;
use App\Services\Operation\ShipmentService;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

/**
 * @return array{warehouse: Warehouse, product: Product, partner: Partner}
 */
function logisticsSoFixtures(): array
{
    return withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        $partner = Partner::query()->where('is_client', true)->firstOrFail();

        $product = Product::query()->create([
            'sku' => 'LOG-SO-'.uniqid(),
            'name' => 'Equipamento logística O.S.',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'rental_enabled' => true,
            'sale_enabled' => true,
            'status' => 'active',
        ]);

        StockBalance::query()->updateOrCreate(
            ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 20, 'reserved_quantity' => 0],
        );

        return compact('warehouse', 'product', 'partner');
    });
}

function logisticsSoRental(Product $product, Partner $partner, float $quantity = 2): CommercialDocument
{
    return withTenant(function () use ($product, $partner, $quantity) {
        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'active',
            'number' => 'LOC-SO-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 100,
            'total' => 100,
        ]);

        $rental->attachParty($partner->id, 'customer');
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

function logisticsSoShipment(CommercialDocument $rental, Warehouse $warehouse, Product $product, float $qty = 1): Shipment
{
    return withTenant(fn () => app(ShipmentService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'occurred_at' => now(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => $qty,
        ]],
    ]));
}

function syncLogisticsSoSettings(array $settings): void
{
    withTenant(fn () => app(TenantSettingService::class)->syncLogisticsServiceOrderSettings($settings));
}

test('modo desligado não gera O.S. no envio e bloqueia ação manual', function () {
    syncLogisticsSoSettings(['shipment_mode' => 'off']);

    ['warehouse' => $warehouse, 'product' => $product, 'partner' => $partner] = logisticsSoFixtures();
    $rental = logisticsSoRental($product, $partner);
    $shipment = logisticsSoShipment($rental, $warehouse, $product);

    withTenant(function () use ($shipment) {
        expect(CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('parent_id', $shipment->id)
            ->count())->toBe(0);
    });

    actingAsTenantUser();

    $this->post(route('operation.shipments.generate-service-order', $shipment->id))
        ->assertSessionHasErrors('service_order');
});

test('modo automático agrupado gera uma O.S. vinculada ao envio', function () {
    syncLogisticsSoSettings([
        'shipment_mode' => 'auto',
        'shipment_grouping' => 'all',
    ]);

    ['warehouse' => $warehouse, 'product' => $product, 'partner' => $partner] = logisticsSoFixtures();
    $rental = logisticsSoRental($product, $partner);
    $shipment = logisticsSoShipment($rental, $warehouse, $product, 2);

    withTenant(function () use ($shipment, $rental) {
        $orders = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('parent_id', $shipment->id)
            ->get();

        expect($orders)->toHaveCount(1);
        expect($orders->first()->metadata['rental_id'] ?? null)->toBe($rental->id);
        expect($orders->first()->metadata['maintenance_type'] ?? null)
            ->toBe(ServiceOrderMaintenanceType::Installation->value);

        expect(fn () => app(LogisticsServiceOrderGenerator::class)->generateForShipmentManual($shipment->fresh('items')))
            ->toThrow(ValidationException::class);
    });
});

test('modo automático por equipamento gera O.S. por linha de item', function () {
    syncLogisticsSoSettings([
        'shipment_mode' => 'auto',
        'shipment_grouping' => 'per_equipment',
    ]);

    ['warehouse' => $warehouse, 'product' => $product, 'partner' => $partner] = logisticsSoFixtures();
    $rental = logisticsSoRental($product, $partner, 2);
    $shipment = logisticsSoShipment($rental, $warehouse, $product, 2);

    withTenant(function () use ($shipment) {
        expect(CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('parent_id', $shipment->id)
            ->count())->toBe(1);
    });
});

test('modo manual gera O.S. somente via endpoint', function () {
    syncLogisticsSoSettings([
        'shipment_mode' => 'manual',
        'shipment_grouping' => 'all',
    ]);

    ['warehouse' => $warehouse, 'product' => $product, 'partner' => $partner] = logisticsSoFixtures();
    $rental = logisticsSoRental($product, $partner);
    $shipment = logisticsSoShipment($rental, $warehouse, $product);

    withTenant(function () use ($shipment) {
        expect(CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('parent_id', $shipment->id)
            ->count())->toBe(0);
    });

    actingAsTenantUser();

    $this->post(route('operation.shipments.generate-service-order', $shipment->id))
        ->assertRedirect();

    withTenant(function () use ($shipment) {
        expect(CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('parent_id', $shipment->id)
            ->count())->toBe(1);
    });

    $this->post(route('operation.shipments.generate-service-order', $shipment->id))
        ->assertSessionHasErrors('service_order');
});

test('retorno em modo automático gera O.S. de inspeção', function () {
    syncLogisticsSoSettings([
        'rental_return_mode' => 'auto',
        'rental_return_grouping' => 'all',
    ]);

    ['warehouse' => $warehouse, 'product' => $product, 'partner' => $partner] = logisticsSoFixtures();
    $rental = logisticsSoRental($product, $partner);
    logisticsSoShipment($rental, $warehouse, $product);

    $return = withTenant(fn () => app(ReturnService::class)->create([
        'commercial_document_id' => $rental->id,
        'warehouse_id' => $warehouse->id,
        'occurred_at' => now(),
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 1,
            'condition' => 'good',
        ]],
    ]));

    withTenant(function () use ($return) {
        $order = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('parent_id', $return->id)
            ->first();

        expect($order)->not->toBeNull();
        expect($order->metadata['maintenance_type'] ?? null)
            ->toBe(ServiceOrderMaintenanceType::Inspection->value);
    });
});

test('configurações de O.S. em envio e retorno persistem em configurações gerais', function () {
    actingAsTenantUser();

    $this->from(route('settings.general.index'))
        ->put(route('settings.general.update'), [
            'shipment_service_order_mode' => 'manual',
            'shipment_service_order_grouping' => 'per_equipment',
            'rental_return_service_order_mode' => 'auto',
            'rental_return_service_order_grouping' => 'all',
        ])
        ->assertRedirect();

    withTenant(function () {
        $settings = app(TenantSettingService::class)->logisticsServiceOrderSettings();

        expect($settings['shipment_mode'])->toBe('manual');
        expect($settings['shipment_grouping'])->toBe('per_equipment');
        expect($settings['rental_return_mode'])->toBe('auto');
        expect($settings['rental_return_grouping'])->toBe('all');
    });
});
