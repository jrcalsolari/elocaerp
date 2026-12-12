<?php

use App\Enums\ControlMode;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode listar produtos', function () {
    actingAsTenantUser();

    $response = $this->get(route('products.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Products/Index'));
});

test('cadastro de produto envia origens oficiais da mercadoria', function () {
    actingAsTenantUser();

    $this->get(route('products.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Products/Index')
            ->has('productFormProps.merchandiseOrigins', 9)
            ->where('productFormProps.merchandiseOrigins.0.code', '0')
        );
});

test('origem da mercadoria aceita apenas códigos da Tabela A da NF-e', function () {
    actingAsTenantUser();

    $this->post(route('products.store'), [
        'name' => 'Produto origem inválida',
        'control_mode' => ControlMode::QuantityTracked->value,
        'origin' => '9',
    ])->assertSessionHasErrors('origin');

    $this->post(route('products.store'), [
        'name' => 'Produto origem nacional',
        'control_mode' => ControlMode::QuantityTracked->value,
        'origin' => '0',
        'sale_enabled' => false,
    ])->assertRedirect();

    withTenant(function () {
        $product = Product::query()->where('name', 'Produto origem nacional')->first();
        expect($product)->not->toBeNull();
        expect($product->origin)->toBe('0');
    });
});

test('produto à venda exige NCM, origem e grupo tributário', function () {
    actingAsTenantUser();

    $this->post(route('products.store'), [
        'name' => 'Produto vendável sem fiscal',
        'control_mode' => ControlMode::QuantityTracked->value,
        'sale_enabled' => true,
    ])->assertSessionHasErrors(['ncm_id', 'origin', 'default_tax_group_id']);
});

test('usuário autenticado pode criar produto', function () {
    actingAsTenantUser();

    $response = $this->post(route('products.store'), [
        'name' => 'Gerador 50kVA',
        'control_mode' => ControlMode::Serialized->value,
        'sale_price' => 500,
        'sale_enabled' => false,
    ]);

    $response->assertRedirect();
    withTenant(function () {
        $product = Product::query()->where('name', 'Gerador 50kVA')->first();
        expect($product)->not->toBeNull();
        expect($product->is_service)->toBeFalse();
    });
});

test('listagem de produtos não inclui serviços', function () {
    actingAsTenantUser();

    $this->get(route('products.index'))
        ->assertInertia(fn ($page) => $page
            ->component('Products/Index')
            ->where('products.data', fn ($products) => collect($products)->every(fn ($p) => ! ($p['is_service'] ?? false)))
        );
});

test('usuário autenticado pode atualizar produto', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->first());

    $response = $this->put(route('products.update', $product), [
        'name' => 'Produto Renomeado',
    ]);

    $response->assertRedirect(route('products.index'));
    withTenant(fn () => expect($product->fresh()->name)->toBe('Produto Renomeado'));
});

test('atualização de produto mantém a busca da listagem no redirecionamento', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->first());

    $response = $this->put(route('products.update', $product), [
        'name' => $product->name,
        '_list' => [
            'search' => 'cimento',
            'sort' => 'name',
            'direction' => 'asc',
            'page' => 2,
            'per_page' => 20,
            'ignored' => ['nested'],
        ],
    ]);

    $response->assertRedirect(route('products.index', [
        'search' => 'cimento',
        'sort' => 'name',
        'direction' => 'asc',
        'page' => 2,
        'per_page' => 20,
    ]));
});

test('usuário autenticado pode excluir produto', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->create([
        'name' => 'Produto Para Excluir',
        'control_mode' => ControlMode::QuantityTracked->value,
    ]));

    $this->delete(route('products.destroy', $product))
        ->assertRedirect(route('products.index'));

    withTenant(fn () => expect(Product::query()->find($product->id))->toBeNull());
});

test('usuário autenticado pode exportar produtos csv', function () {
    actingAsTenantUser();

    $response = $this->get(route('products.export', [
        'format' => 'csv',
        'columns' => ['name', 'sku'],
    ]));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');
});
