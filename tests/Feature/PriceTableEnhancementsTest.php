<?php

use App\Enums\PriceTablePurpose;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\PriceTableItemPeriod;
use App\Models\Product;
use App\Services\Commercial\PriceTableService;
use App\Services\Commercial\PricingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('price table default is exclusive per purpose', function () {
    actingAsTenantUser();

    withTenant(function () {
        $saleDefault = PriceTable::query()->create([
            'name' => 'Venda Default Test',
            'purpose' => PriceTablePurpose::Sale,
            'is_default' => true,
            'currency' => 'BRL',
            'active' => true,
        ]);

        $saleOther = PriceTable::query()->create([
            'name' => 'Venda Secundária Test',
            'purpose' => PriceTablePurpose::Sale,
            'is_default' => true,
            'currency' => 'BRL',
            'active' => true,
        ]);

        expect($saleDefault->fresh()->is_default)->toBeFalse()
            ->and($saleOther->fresh()->is_default)->toBeTrue();

        $rentalDefault = PriceTable::query()->create([
            'name' => 'Locação Default Test',
            'purpose' => PriceTablePurpose::Rental,
            'is_default' => true,
            'period_brackets' => [7, 15],
            'currency' => 'BRL',
            'active' => true,
        ]);

        expect($rentalDefault->fresh()->is_default)->toBeTrue();
    });
});

test('price table service syncs rental period prices', function () {
    actingAsTenantUser();

    withTenant(function () {
        $product = Product::query()->where('is_service', false)->firstOrFail();

        $table = app(PriceTableService::class)->create([
            'name' => 'Locação Sync Test',
            'purpose' => PriceTablePurpose::Rental->value,
            'currency' => 'BRL',
            'active' => true,
            'is_default' => false,
            'period_brackets' => [7, 15],
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_price' => 90,
                    'periods' => [
                        ['up_to_days' => 7, 'unit_price' => 50],
                        ['up_to_days' => 15, 'unit_price' => 90],
                    ],
                ],
            ],
        ]);

        $item = $table->items()->with('periods')->first();
        $item?->refresh();

        expect($item)->not->toBeNull()
            ->and((float) $item->unit_price)->toBe(90.0)
            ->and($item->periods)->toHaveCount(2)
            ->and((float) $item->periods->firstWhere('up_to_days', 7)->unit_price)->toBe(50.0);
    });
});

test('pricing service resolves rental period tiers', function () {
    actingAsTenantUser();

    withTenant(function () {
        $product = Product::query()->where('is_service', false)->firstOrFail();

        $table = PriceTable::query()->create([
            'name' => 'Locação Pricing Test',
            'purpose' => PriceTablePurpose::Rental,
            'period_brackets' => [7, 15, 30],
            'currency' => 'BRL',
            'active' => true,
        ]);

        $item = PriceTableItem::query()->create([
            'price_table_id' => $table->id,
            'product_id' => $product->id,
            'unit_price' => 150,
        ]);

        foreach ([7 => 50, 15 => 90, 30 => 150] as $days => $price) {
            PriceTableItemPeriod::query()->create([
                'price_table_item_id' => $item->id,
                'up_to_days' => $days,
                'unit_price' => $price,
            ]);
        }

        $service = app(PricingService::class);

        expect($service->resolvePrice($product->id, null, $table->id, 7))->toBe(50.0)
            ->and($service->resolvePrice($product->id, null, $table->id, 10))->toBe(90.0)
            ->and($service->resolvePrice($product->id, null, $table->id, 40))->toBe(150.0);
    });
});

test('default table lookup returns purpose specific table', function () {
    actingAsTenantUser();

    withTenant(function () {
        PriceTable::query()->create([
            'name' => 'Venda Default Lookup',
            'purpose' => PriceTablePurpose::Sale,
            'is_default' => true,
            'currency' => 'BRL',
            'active' => true,
        ]);

        $rental = PriceTable::query()->create([
            'name' => 'Locação Default Lookup',
            'purpose' => PriceTablePurpose::Rental,
            'is_default' => true,
            'period_brackets' => [7],
            'currency' => 'BRL',
            'active' => true,
        ]);

        expect(PriceTableService::defaultForPurpose(PriceTablePurpose::Rental)?->id)->toBe($rental->id);
    });
});

test('sale create receives default sale price table props', function () {
    actingAsTenantUser();

    $response = $this->get(route('operation.sales.index', ['_modal' => 'create']));

    $response->assertOk();

    $props = $response->original->getData()['page']['props']['createFormProps'] ?? [];

    expect($props)->toHaveKeys(['priceTables', 'priceTableItems', 'defaultSalePriceTableId'])
        ->and(collect($props['priceTables'])->every(fn ($table) => $table['purpose'] === 'sale'))->toBeTrue();
});

test('price table store persists and edit modal returns the record', function () {
    actingAsTenantUser();

    $this->post(route('commercial.price-tables.store'), [
        'name' => 'QA Tabela Persist',
        'purpose' => PriceTablePurpose::Sale->value,
        'currency' => 'BRL',
        'active' => true,
        'is_default' => false,
    ])->assertRedirect(route('commercial.price-tables.index'));

    $table = withTenant(fn () => PriceTable::query()->where('name', 'QA Tabela Persist')->first());

    expect($table)->not->toBeNull();

    $this->get(route('commercial.price-tables.index', [
        '_modal' => 'edit',
        '_record' => $table->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Commercial/PriceTables/Index')
        ->where('modalProps.record.id', $table->id)
        ->where('modalProps.record.name', 'QA Tabela Persist'));
});

test('price table search empty state returns no rows', function () {
    actingAsTenantUser();

    $this->get(route('commercial.price-tables.index', ['search' => 'ZZZ-QA-EMPTY']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/PriceTables/Index')
            ->where('items.total', 0)
            ->where('filters.search', 'ZZZ-QA-EMPTY'));
});

test('rental create receives default rental price table props', function () {
    actingAsTenantUser();

    $response = $this->get(route('commercial.rentals.index', ['_modal' => 'rental']));

    $response->assertOk();

    $props = $response->original->getData()['page']['props']['documentFormProps'] ?? [];

    expect($props)->toHaveKeys(['rentalPriceTables', 'rentalPriceTableItems', 'defaultRentalPriceTableId'])
        ->and(collect($props['rentalPriceTables'])->every(fn ($table) => $table['purpose'] === 'rental'))->toBeTrue();
});
