<?php

use App\Enums\ControlMode;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode listar serviços', function () {
    actingAsTenantUser();

    $response = $this->get(route('services.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Services/Index'));
});

test('listagem de serviços inclui serviço demo e exclui produtos', function () {
    actingAsTenantUser();

    $response = $this->get(route('services.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Services/Index')
        ->has('services.data')
        ->where('services.data', fn ($services) => collect($services)->contains(fn ($s) => ($s['sku'] ?? null) === 'SRV-MONT'))
    );

    $this->get(route('products.index'))
        ->assertInertia(fn ($page) => $page
            ->component('Products/Index')
            ->where('products.data', fn ($products) => collect($products)->every(fn ($p) => ! ($p['is_service'] ?? false)))
        );
});

test('usuário autenticado pode criar serviço', function () {
    actingAsTenantUser();

    $response = $this->post(route('services.store'), [
        'name' => 'Instalação elétrica',
        'sale_price' => 350,
    ]);

    $response->assertRedirect();
    withTenant(function () {
        $service = Product::query()->where('name', 'Instalação elétrica')->first();
        expect($service)->not->toBeNull();
        expect($service->is_service)->toBeTrue();
        expect($service->control_mode)->toBe(ControlMode::Service);
        expect($service->tracks_stock)->toBeFalse();
    });
});

test('usuário autenticado pode atualizar serviço', function () {
    actingAsTenantUser();

    $service = withTenant(fn () => Product::query()->catalogServices()->first());

    $response = $this->put(route('services.update', $service), [
        'name' => 'Serviço Renomeado',
    ]);

    $response->assertRedirect(route('services.index'));
    withTenant(fn () => expect($service->fresh()->name)->toBe('Serviço Renomeado'));
});

test('usuário autenticado pode excluir serviço', function () {
    actingAsTenantUser();

    $service = withTenant(fn () => Product::query()->create([
        'name' => 'Serviço Para Excluir',
        'control_mode' => ControlMode::Service,
        'is_service' => true,
    ]));

    $this->delete(route('services.destroy', $service))
        ->assertRedirect(route('services.index'));

    withTenant(fn () => expect(Product::query()->find($service->id))->toBeNull());
});

test('usuário autenticado pode exportar serviços csv', function () {
    actingAsTenantUser();

    $response = $this->get(route('services.export', [
        'format' => 'csv',
        'columns' => ['name'],
    ]));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');
});

test('não é possível editar serviço pela rota de produtos', function () {
    actingAsTenantUser();

    $service = withTenant(fn () => Product::query()->catalogServices()->first());

    $this->get(route('products.edit', $service))->assertNotFound();
});

test('não é possível atualizar produto pela rota de serviços', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->catalogProducts()->first());

    $this->put(route('services.update', $product), [
        'name' => 'Tentativa inválida',
    ])->assertNotFound();
});

test('store de produto força is_service false', function () {
    actingAsTenantUser();

    $this->post(route('products.store'), [
        'name' => 'Produto com flag serviço',
        'control_mode' => ControlMode::QuantityTracked->value,
        'is_service' => true,
        'sale_price' => 100,
        'sale_enabled' => false,
    ]);

    withTenant(function () {
        $product = Product::query()->where('name', 'Produto com flag serviço')->first();
        expect($product)->not->toBeNull();
        expect($product->is_service)->toBeFalse();
    });
});
