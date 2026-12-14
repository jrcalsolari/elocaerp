<?php

use App\Enums\ControlMode;
use App\Enums\PriceTablePurpose;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Commercial\PricingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function pricedProduct(string $name, float $salePrice): Product
{
    return Product::query()->create([
        'sku' => 'PRECO-'.uniqid(),
        'name' => $name,
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'status' => 'active',
        'sale_price' => $salePrice,
    ]);
}

test('item sem preço recebe o preço da tabela ou do produto e item com preço informado fica como está', function () {
    withTenant(function () {
        $listed = pricedProduct('Produto na tabela', 100);
        $unlisted = pricedProduct('Produto fora da tabela', 40);
        $table = PriceTable::query()->create(['name' => 'Tabela do teste', 'purpose' => PriceTablePurpose::Sale, 'active' => true]);
        PriceTableItem::query()->create(['price_table_id' => $table->id, 'product_id' => $listed->id, 'unit_price' => 80]);

        $items = app(PricingService::class)->fillMissingUnitPrices([
            ['product_id' => $listed->id, 'quantity' => 1],
            ['product_id' => $unlisted->id, 'quantity' => 1],
            ['product_id' => $unlisted->id, 'quantity' => 1, 'unit_price' => 0],
            ['product_id' => $unlisted->id, 'quantity' => 1, 'unit_price' => 55],
        ], PriceTablePurpose::Sale, $table->id);

        expect(array_column($items, 'unit_price'))->toBe([80.0, 40.0, 0, 55]);
    });
});

test('venda criada pela rota sem preço no item usa o preço do produto no total', function () {
    actingAsTenantUser();
    $product = pricedProduct('Produto da venda sem preço', 30);
    $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
    StockBalance::query()->updateOrCreate(
        ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
        ['quantity' => 10, 'reserved_quantity' => 0],
    );
    $client = Partner::query()->where('is_client', true)->firstOrFail();

    $this->post(route('operation.sales.store'), [
        'partner_id' => $client->id,
        'warehouse_id' => $warehouse->id,
        'items' => [['product_id' => $product->id, 'quantity' => 3]],
    ])->assertSessionHasNoErrors();

    $sale = CommercialDocument::query()->where('type', 'sale')->latest()->with('items')->firstOrFail();

    expect((float) $sale->items->first()->unit_price)->toBe(30.0)
        ->and((float) $sale->total)->toBe(90.0);
});
