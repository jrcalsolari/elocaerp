<?php

use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CustomFieldDefinition;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('bem persiste campos customizados como produto', function () {
    actingAsTenantUser();

    [$product, $assetTypeId] = withTenant(function () {
        $product = Product::query()->where('control_mode', ControlMode::Serialized)->first();

        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::Asset->value,
            'key' => 'horimetro_base',
            'label' => 'Horímetro base',
            'type' => 'number',
            'sort_order' => 1,
            'active' => true,
        ]);

        return [$product, AssetType::query()->value('id')];
    });

    $this->post(route('products.assets.store', $product), [
        'asset_type_id' => $assetTypeId,
        'serial_number' => 'TEST-SN-CF-'.uniqid(),
        'asset_tag' => 'PAT-CF-'.uniqid(),
        'custom_fields' => ['horimetro_base' => '1542'],
    ])->assertRedirect();

    withTenant(function () use ($product) {
        $asset = Asset::query()
            ->where('product_id', $product->id)
            ->where('serial_number', 'like', 'TEST-SN-CF-%')
            ->latest('id')
            ->first();

        expect($asset)->not->toBeNull();
        expect($asset->custom_fields)->toMatchArray(['horimetro_base' => '1542']);
    });
});

test('bem atualiza campos customizados', function () {
    actingAsTenantUser();

    [$product, $asset, $assetTypeId] = withTenant(function () {
        $product = Product::query()->where('control_mode', ControlMode::Serialized)->first();

        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::Asset->value,
            'key' => 'voltagem',
            'label' => 'Voltagem',
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
        ]);

        $assetTypeId = AssetType::query()->value('id');

        $asset = $product->assets()->create([
            'asset_type_id' => $assetTypeId,
            'serial_number' => 'TEST-SN-CF-UPD',
            'asset_tag' => 'PAT-CF-UPD',
            'status' => 'available',
            'custom_fields' => ['voltagem' => '110V'],
        ]);

        return [$product, $asset, $assetTypeId];
    });

    $this->put(route('products.assets.update', [$product, $asset]), [
        'asset_type_id' => $assetTypeId,
        'serial_number' => 'TEST-SN-CF-UPD',
        'asset_tag' => 'PAT-CF-UPD',
        'custom_fields' => ['voltagem' => '220V'],
    ])->assertRedirect();

    withTenant(function () use ($asset) {
        expect($asset->fresh()->custom_fields)->toMatchArray(['voltagem' => '220V']);
    });
});
