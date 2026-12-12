<?php

use App\Models\Asset;
use App\Models\Product;
use App\Support\UniqueKeyNormalizer;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('lookup QR de equipamento retorna JSON', function () {
    actingAsTenantUser();

    $tag = 'EQ-FIELD-'.uniqid();

    withTenant(function () use ($tag) {
        $product = Product::query()->create([
            'name' => 'Equipamento Field',
            'is_service' => false,
            'status' => 'active',
        ]);

        Asset::query()->create([
            'product_id' => $product->id,
            'asset_tag' => $tag,
            'asset_tag_key' => UniqueKeyNormalizer::normalizeAssetTag($tag),
            'serial_number' => $tag,
            'status' => 'available',
        ]);
    });

    $this->getJson(route('field.assets.qr', ['tag' => $tag]))
        ->assertOk()
        ->assertJsonPath('data.asset_tag', $tag);
});
