<?php

use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Models\AssetType;
use App\Models\FormRequiredField;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('bem exige campo extra configurado pelo tenant', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());
    $assetTypeId = withTenant(fn () => AssetType::query()->value('id'));

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::Asset,
            'scope' => 'asset',
            'field_key' => 'asset_tag',
        ]);
    });

    $this->from(route('products.edit', ['product' => $product, 'tab' => 'bens']))
        ->post(route('products.assets.store', $product), [
            'asset_type_id' => $assetTypeId,
            'serial_number' => 'REQ-TEST-'.uniqid(),
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('asset_tag');

    $this->from(route('products.edit', ['product' => $product, 'tab' => 'bens']))
        ->post(route('products.assets.store', $product), [
            'asset_type_id' => $assetTypeId,
            'serial_number' => 'REQ-TEST-OK-'.uniqid(),
            'asset_tag' => 'PAT-REQ-001',
        ])
        ->assertRedirect();
});

test('tipo e série permanecem obrigatórios sem configuração extra', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());

    $this->from(route('products.edit', ['product' => $product, 'tab' => 'bens']))
        ->post(route('products.assets.store', $product), [])
        ->assertRedirect()
        ->assertSessionHasErrors(['asset_type_id', 'serial_number']);
});

test('painel de bens expõe requiredFields resolvidos', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->where('control_mode', ControlMode::Serialized)->first());

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::Asset,
            'scope' => 'asset',
            'field_key' => 'manufacturer',
        ]);
    });

    $response = $this->get(route('products.edit', ['product' => $product, 'tab' => 'bens']));

    $response->assertOk();

    $requiredFields = $response->original->getData()['page']['props']['assetRequiredFields'];

    expect($requiredFields)->toContain('asset_type_id')
        ->and($requiredFields)->toContain('serial_number')
        ->and($requiredFields)->toContain('manufacturer');
});

test('configuração de campos obrigatórios inclui entidade bem seriado', function () {
    actingAsTenantUser();

    $this->get(route('settings.form-required-fields.index', ['entity' => 'asset']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/FormRequiredFields/Index')
            ->where('entityType', 'asset')
            ->where('scope', 'asset')
            ->has('fields', 18));
});
