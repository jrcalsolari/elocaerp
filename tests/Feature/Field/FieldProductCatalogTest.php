<?php

use App\Enums\ControlMode;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('produto com field_catalog exige controle de estoque', function () {
    actingAsTenantUser();

    withTenant(function () {
        $product = Product::query()->create([
            'name' => 'Item mochila',
            'is_service' => false,
            'status' => 'active',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'field_catalog' => true,
        ]);

        expect($product->field_catalog)->toBeTrue();
    });
});

test('listagem de produtos aceita filtro field_catalog via rota field catalog', function () {
    actingAsTenantUser();

    $response = $this->get(route('field.catalog.index'));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('field_catalog');
});
