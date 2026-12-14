<?php

use App\Enums\ControlMode;
use App\Enums\PriceTablePurpose;
use App\Models\Partner;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Commercial\PriceTableService;
use App\Services\Commercial\PricingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qa2rPricedProduct(float $salePrice): Product
{
    return Product::query()->create([
        'sku' => 'QA2R-PRC-'.uniqid(),
        'name' => 'Produto QA2R '.uniqid(),
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'rental_enabled' => true,
        'status' => 'active',
        'sale_price' => $salePrice,
    ]);
}

test('QA2-COM-013: padrão fora da vigência não é trocada pela primeira tabela vigente em ordem alfabética', function () {
    actingAsTenantUser();

    [$upcomingDefault, $special] = withTenant(function () {
        PriceTable::query()->where('purpose', PriceTablePurpose::Sale)->update(['is_default' => false]);

        return [
            PriceTable::query()->create([
                'name' => 'QA2R Futura Padrao', 'purpose' => PriceTablePurpose::Sale, 'active' => true, 'is_default' => true,
                'valid_from' => now()->addMonth()->toDateString(),
            ]),
            PriceTable::query()->create(['name' => 'AAA QA2R Promocao', 'purpose' => PriceTablePurpose::Sale, 'active' => true]),
        ];
    });

    expect(withTenant(fn () => PriceTableService::defaultForPurpose(PriceTablePurpose::Sale)))->toBeNull()
        ->and(withTenant(fn () => app(PricingService::class)->defaultTableId(PriceTablePurpose::Sale)))->toBeNull()
        ->and(withTenant(fn () => PriceTableService::defaultForPurpose(PriceTablePurpose::Sale, now()->addMonths(1)->addDay()->toDateString())?->id))->toBe($upcomingDefault->id);

    $product = withTenant(function () use ($special) {
        $product = qa2rPricedProduct(55);
        PriceTableItem::query()->create(['price_table_id' => $special->id, 'product_id' => $product->id, 'unit_price' => 9.99]);

        return $product;
    });

    $items = withTenant(fn () => app(PricingService::class)->fillMissingUnitPrices([['product_id' => $product->id, 'quantity' => 1]], PriceTablePurpose::Sale));

    expect($items[0]['unit_price'])->toBe(55.0);
});

test('QA2-COM-012: catálogo da edição traz a tabela gravada no documento, mesmo inativa ou excluída, marcada', function () {
    actingAsTenantUser();

    [$deleted, $inactive] = withTenant(function () {
        $deleted = PriceTable::query()->create(['name' => 'QA2R Excluida', 'purpose' => PriceTablePurpose::Sale, 'active' => true]);
        $deleted->delete();

        return [
            $deleted,
            PriceTable::query()->create(['name' => 'QA2R Inativa', 'purpose' => PriceTablePurpose::Sale, 'active' => false]),
        ];
    });

    $plain = withTenant(fn () => collect(PriceTableService::documentCatalogForPurpose(PriceTablePurpose::Sale))->keyBy('id'));
    $withDeleted = withTenant(fn () => collect(PriceTableService::documentCatalogForPurpose(PriceTablePurpose::Sale, $deleted->id))->keyBy('id'));
    $withInactive = withTenant(fn () => collect(PriceTableService::documentCatalogForPurpose(PriceTablePurpose::Sale, $inactive->id))->keyBy('id'));

    expect($plain->has($deleted->id))->toBeFalse()
        ->and($plain->has($inactive->id))->toBeFalse()
        ->and($plain->every(fn (array $table) => $table['unavailable'] === false))->toBeTrue()
        ->and($withDeleted->get($deleted->id)['unavailable'] ?? null)->toBeTrue()
        ->and($withDeleted->has($inactive->id))->toBeFalse()
        ->and($withInactive->get($inactive->id)['unavailable'] ?? null)->toBeTrue();
});

test('QA2-COM-020: locação usa o início como data de vigência da tabela, a mesma do seletor', function () {
    actingAsTenantUser();

    [$product, $februaryTable, $client] = withTenant(function () {
        $product = qa2rPricedProduct(55);
        $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
        StockBalance::query()->create(['product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'quantity' => 50, 'reserved_quantity' => 0]);
        $table = PriceTable::query()->create([
            'name' => 'QA2R Locacao Fev', 'purpose' => PriceTablePurpose::Rental, 'active' => true, 'period_brackets' => [30],
            'valid_from' => now()->addMonths(2)->startOfMonth()->toDateString(),
            'valid_until' => now()->addMonths(2)->endOfMonth()->toDateString(),
        ]);
        PriceTableItem::query()->create(['price_table_id' => $table->id, 'product_id' => $product->id, 'unit_price' => 7.77]);

        return [$product, $table, Partner::query()->where('is_client', true)->firstOrFail()];
    });

    $start = now()->addMonths(2)->startOfMonth()->addDays(4)->toDateString();
    $payload = [
        'partner_id' => $client->id,
        'price_table_id' => $februaryTable->id,
        'issue_date' => now()->toDateString(),
        'start_date' => $start,
        'end_date' => now()->addMonths(2)->startOfMonth()->addDays(19)->toDateString(),
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 7.77]],
    ];

    $this->post(route('commercial.rentals.store'), $payload)->assertSessionDoesntHaveErrors('price_table_id');

    $this->post(route('commercial.rentals.store'), [...$payload, 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(5)->toDateString()])
        ->assertSessionHasErrors('price_table_id');

    $items = withTenant(fn () => app(PricingService::class)->fillMissingUnitPrices(
        [['product_id' => $product->id, 'quantity' => 1]],
        PriceTablePurpose::Rental,
        $februaryTable->id,
        $start,
        $payload['end_date'],
        $start,
    ));

    expect($items[0]['unit_price'])->toBe(7.77);
});
