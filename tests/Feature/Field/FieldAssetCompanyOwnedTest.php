<?php

use App\Models\Asset;
use App\Models\Product;
use App\Support\UniqueKeyNormalizer;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('scope rentable exclui patrimônio da empresa', function () {
    withTenant(function () {
        $product = Product::query()->create([
            'name' => 'Equipamento teste',
            'is_service' => false,
            'status' => 'active',
        ]);

        $rentableId = Asset::query()->create([
            'product_id' => $product->id,
            'asset_tag' => 'RENT-1',
            'asset_tag_key' => UniqueKeyNormalizer::normalizeAssetTag('RENT-1'),
            'serial_number' => 'RENT-1',
            'status' => 'available',
            'is_company_owned' => false,
        ])->id;

        $ownedId = Asset::query()->create([
            'product_id' => $product->id,
            'asset_tag' => 'OWN-1',
            'asset_tag_key' => UniqueKeyNormalizer::normalizeAssetTag('OWN-1'),
            'serial_number' => 'OWN-1',
            'status' => 'available',
            'is_company_owned' => true,
            'field_fleet_enabled' => true,
        ])->id;

        $rentableIds = Asset::query()->rentableForRental()->pluck('id')->all();

        expect($rentableIds)->toContain($rentableId)->not->toContain($ownedId);
    });
});

test('redirect de veículos field aponta para equipamentos company owned', function () {
    actingAsTenantUser();

    $response = $this->get(route('field.vehicles.index'));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('is_company_owned');
});
