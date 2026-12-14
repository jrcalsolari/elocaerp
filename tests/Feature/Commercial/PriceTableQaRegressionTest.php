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
use App\Services\Commercial\PriceTableService;
use App\Services\Commercial\PricingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function qaPricedProduct(float $salePrice): Product
{
    return Product::query()->create([
        'sku' => 'QA2-PRC-'.uniqid(),
        'name' => 'Produto QA2 '.uniqid(),
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'status' => 'active',
        'sale_price' => $salePrice,
    ]);
}

test('QA2-COM-001: tabela de venda é criada e editada com period_brackets vazio, como o form envia', function () {
    actingAsTenantUser();

    $this->post(route('commercial.price-tables.store'), [
        'name' => 'QA2 Venda UI',
        'purpose' => PriceTablePurpose::Sale->value,
        'currency' => 'BRL',
        'active' => true,
        'is_default' => false,
        'period_brackets' => [],
        'items' => [],
    ])->assertSessionHasNoErrors()->assertRedirect(route('commercial.price-tables.index'));

    $table = withTenant(fn () => PriceTable::query()->where('name', 'QA2 Venda UI')->firstOrFail());

    $this->put(route('commercial.price-tables.update', $table->id), [
        'name' => 'QA2 Venda UI editada',
        'purpose' => PriceTablePurpose::Sale->value,
        'currency' => 'BRL',
        'active' => true,
        'is_default' => false,
        'period_brackets' => [],
        'items' => [],
    ])->assertSessionHasNoErrors();

    expect(withTenant(fn () => $table->fresh()->name))->toBe('QA2 Venda UI editada');
});

test('QA2-COM-001: tabela de locação continua exigindo faixa de dias', function () {
    actingAsTenantUser();

    $this->post(route('commercial.price-tables.store'), [
        'name' => 'QA2 Locação sem faixa',
        'purpose' => PriceTablePurpose::Rental->value,
        'period_brackets' => [],
    ])->assertSessionHasErrors(['period_brackets' => 'Informe ao menos uma faixa de dias para tabela de locação.']);
});

test('QA2-X-001: validação da tabela de preço usa nomes de campo legíveis', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => qaPricedProduct(10));

    $response = $this->post(route('commercial.price-tables.store'), [
        'name' => 'QA2 Mensagens',
        'purpose' => PriceTablePurpose::Rental->value,
        'valid_from' => '2026-12-10',
        'valid_until' => '2026-12-01',
        'period_brackets' => [2.5],
        'items' => [['product_id' => $product->id, 'unit_price' => -1]],
    ]);

    $response->assertSessionHasErrors([
        'valid_until' => 'Válida até deve ser igual ou posterior a Válida de.',
        'items.0.unit_price' => 'O preço não pode ser negativo.',
        'period_brackets.0' => 'A faixa de período deve ser um número inteiro de dias (ex.: 7, 15, 30).',
    ]);
});

test('QA2-COM-002: tabela vencida ou futura não entra no seletor nem vira padrão', function () {
    actingAsTenantUser();

    [$current, $expired, $upcoming] = withTenant(function () {
        PriceTable::query()->where('purpose', PriceTablePurpose::Sale)->update(['is_default' => false]);

        $current = PriceTable::query()->create(['name' => 'QA2 Vigente', 'purpose' => PriceTablePurpose::Sale, 'active' => true]);
        $expired = PriceTable::query()->create([
            'name' => 'QA2 Vencida', 'purpose' => PriceTablePurpose::Sale, 'active' => true,
            'valid_from' => now()->subMonths(3)->toDateString(), 'valid_until' => now()->subMonths(2)->toDateString(),
        ]);
        $upcoming = PriceTable::query()->create([
            'name' => 'QA2 Futura Padrao', 'purpose' => PriceTablePurpose::Sale, 'active' => true, 'is_default' => true,
            'valid_from' => now()->addMonth()->toDateString(),
        ]);

        return [$current, $expired, $upcoming];
    });

    $ids = withTenant(fn () => array_column(PriceTableService::catalogForPurpose(PriceTablePurpose::Sale), 'id'));

    expect($ids)->toContain($current->id)
        ->not->toContain($expired->id)
        ->not->toContain($upcoming->id)
        ->and(withTenant(fn () => PriceTableService::defaultForPurpose(PriceTablePurpose::Sale)?->id))->not->toBe($upcoming->id)
        ->and(withTenant(fn () => PriceTableService::defaultForPurpose(PriceTablePurpose::Sale, now()->addMonths(2)->toDateString())?->id))->toBe($upcoming->id);

    $this->get(route('commercial.price-tables.index', ['search' => 'QA2']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('items.data', fn ($rows) => collect($rows)->pluck('validity_status', 'name')->all() === [
                'QA2 Futura Padrao' => 'upcoming',
                'QA2 Vencida' => 'expired',
                'QA2 Vigente' => 'current',
            ]));
});

test('QA2-COM-002: preço de tabela vencida não é aplicado e o documento recusa a tabela fora da vigência', function () {
    actingAsTenantUser();

    [$product, $expired] = withTenant(function () {
        PriceTable::query()->where('purpose', PriceTablePurpose::Sale)->update(['active' => false]);
        $product = qaPricedProduct(55);
        $expired = PriceTable::query()->create([
            'name' => 'QA2 Tabela Expirada', 'purpose' => PriceTablePurpose::Sale, 'active' => true,
            'valid_from' => '2026-01-01', 'valid_until' => now()->subDay()->toDateString(),
        ]);
        PriceTableItem::query()->create(['price_table_id' => $expired->id, 'product_id' => $product->id, 'unit_price' => 11.11]);

        return [$product, $expired];
    });

    $items = withTenant(fn () => app(PricingService::class)->fillMissingUnitPrices(
        [['product_id' => $product->id, 'quantity' => 1]],
        PriceTablePurpose::Sale,
        $expired->id,
    ));

    expect($items[0]['unit_price'])->toBe(55.0);

    $warehouse = withTenant(fn () => Warehouse::query()->where('active', true)->firstOrFail());
    withTenant(fn () => StockBalance::query()->updateOrCreate(
        ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
        ['quantity' => 10, 'reserved_quantity' => 0],
    ));
    $client = withTenant(fn () => Partner::query()->where('is_client', true)->firstOrFail());

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'price_table_id' => $expired->id,
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 11.11]],
    ])->assertSessionHasErrors('price_table_id');
});

test('QA2-COM-003: tabela usada por documento não pode ser excluída', function () {
    actingAsTenantUser();

    $table = withTenant(function () {
        $table = PriceTable::query()->create(['name' => 'QA2 Em uso', 'purpose' => PriceTablePurpose::Sale, 'active' => true]);
        CommercialDocument::query()->create(['type' => 'quotation', 'status' => 'draft', 'total' => 0, 'price_table_id' => $table->id]);

        return $table;
    });

    $this->delete(route('commercial.price-tables.destroy', $table->id))
        ->assertSessionHasErrors(['delete' => 'Não é possível excluir: existem vínculos com 1 documento(s) comercial(is) que usam esta tabela (inative a tabela em vez de excluir).']);

    expect(withTenant(fn () => PriceTable::query()->whereKey($table->id)->exists()))->toBeTrue();
});

test('QA2-COM-004: nome de tabela excluída pode ser reaproveitado', function () {
    actingAsTenantUser();

    withTenant(fn () => PriceTable::query()->create(['name' => 'QA2 Reaproveitar', 'purpose' => PriceTablePurpose::Sale, 'active' => true])->delete());

    $this->post(route('commercial.price-tables.store'), [
        'name' => 'QA2 Reaproveitar',
        'purpose' => PriceTablePurpose::Sale->value,
        'period_brackets' => [],
    ])->assertSessionHasNoErrors();

    $this->post(route('commercial.price-tables.store'), [
        'name' => 'QA2 Reaproveitar',
        'purpose' => PriceTablePurpose::Sale->value,
    ])->assertSessionHasErrors(['name' => 'Já existe uma tabela de preço com este nome.']);

    expect(withTenant(fn () => PriceTable::withTrashed()->where('name', 'QA2 Reaproveitar')->count()))->toBe(2);
});
