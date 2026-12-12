<?php

use App\Enums\EntityType;
use App\Models\FormRequiredField;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('produto exige campo extra configurado pelo tenant', function () {
    actingAsTenantUser();

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::Product,
            'scope' => 'product',
            'field_key' => 'sku',
        ]);
    });

    $this->post(route('products.store'), [
        'name' => 'Produto Sem SKU',
        'control_mode' => 'quantity_tracked',
    ])->assertSessionHasErrors('sku');

    $this->post(route('products.store'), [
        'name' => 'Produto Com SKU',
        'control_mode' => 'quantity_tracked',
        'sku' => 'SKU-TEST-001',
        'sale_enabled' => false,
    ])->assertRedirect();
});

test('name e control_mode permanecem obrigatórios sem configuração extra', function () {
    actingAsTenantUser();

    $this->post(route('products.store'), [
        'sku' => 'SKU-ONLY',
    ])->assertSessionHasErrors(['name', 'control_mode']);
});

test('formulário de produto expõe requiredFields resolvidos', function () {
    actingAsTenantUser();

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::Product,
            'scope' => 'product',
            'field_key' => 'sku',
        ]);
    });

    $response = $this->get(route('products.create'));

    $response->assertOk();

    $requiredFields = $response->original->getData()['page']['props']['requiredFields'];

    expect($requiredFields)->toContain('name')
        ->and($requiredFields)->toContain('control_mode')
        ->and($requiredFields)->toContain('sku');
});
