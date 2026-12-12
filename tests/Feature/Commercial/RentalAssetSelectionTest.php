<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('configuração de seleção de bem persiste em tenant_settings', function () {
    actingAsTenantUser();
    $this->put(route('settings.general.update'), [
        'rental_asset_selection_enabled' => true,
        'rental_asset_selection_required' => true,
    ])->assertRedirect();

    withTenant(function () {
        $settings = app(TenantSettingService::class)->rentalAssetSelection();

        expect($settings['enabled'])->toBeTrue();
        expect($settings['required'])->toBeTrue();
    });
});

test('locação exige bem quando configuração obrigatória', function () {
    actingAsTenantUser();

    withTenant(function () {
        app(TenantSettingService::class)->syncRentalAssetSelection([
            'enabled' => true,
            'required' => true,
        ]);
    });

    [$client, $product] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->first();
        $product = Product::query()->first();

        Product::query()->whereKey($product->id)->update([
            'control_mode' => ControlMode::Serialized->value,
            'rental_enabled' => true,
            'is_service' => false,
        ]);

        return [$client, $product->fresh()];
    });

    $this->from(route('commercial.rentals.index'))
        ->post(route('commercial.rentals.store'), [
            'partner_id' => $client->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 250],
            ],
        ])
        ->assertRedirect(route('commercial.rentals.index'))
        ->assertSessionHasErrors('items.0.asset_ids');
});

test('locação aceita bem opcional na abertura e permite vincular após aprovação', function () {
    actingAsTenantUser();

    withTenant(function () {
        app(TenantSettingService::class)->syncRentalAssetSelection([
            'enabled' => true,
            'required' => false,
        ]);
    });

    [$client, $product, $asset] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->first();
        $product = Product::query()->first();

        Product::query()->whereKey($product->id)->update([
            'control_mode' => ControlMode::Serialized->value,
            'rental_enabled' => true,
            'is_service' => false,
        ]);

        $product = $product->fresh();

        $asset = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => 'SN-RENTAL-OPT-'.uniqid(),
            'status' => 'available',
        ]);

        return [$client, $product, $asset];
    });

    $this->post(route('commercial.rentals.store'), [
        'partner_id' => $client->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(7)->toDateString(),
        'requires_approval' => true,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 250, 'asset_ids' => []],
        ],
    ])->assertRedirect(route('commercial.rentals.index'));

    $rental = withTenant(fn () => CommercialDocument::query()
        ->where('type', 'rental')
        ->where('status', CommercialDocumentStatus::Pending->value)
        ->latest('id')
        ->first());

    expect($rental)->not->toBeNull();

    $this->post(route('commercial.rentals.transition', $rental), [
        'status' => 'approved',
    ])->assertRedirect();

    $this->post(route('commercial.rentals.assign-assets', $rental), [
        'items' => [
            ['product_id' => $product->id, 'asset_ids' => [$asset->id]],
        ],
    ])->assertRedirect();

    withTenant(function () use ($rental, $asset) {
        $fresh = $rental->fresh(['commitments']);

        expect(
            $fresh->commitments->where('asset_id', $asset->id)->count(),
        )->toBe(1);
    });
});

test('locação grava commitments com asset_ids informados', function () {
    actingAsTenantUser();

    withTenant(function () {
        app(TenantSettingService::class)->syncRentalAssetSelection([
            'enabled' => true,
            'required' => true,
        ]);
    });

    [$client, $product, $asset] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->first();
        $product = Product::query()->first();

        Product::query()->whereKey($product->id)->update([
            'control_mode' => ControlMode::Serialized->value,
            'rental_enabled' => true,
            'is_service' => false,
        ]);

        $product = $product->fresh();

        $asset = Asset::query()->firstWhere('product_id', $product->id)
            ?? Asset::query()->create([
                'product_id' => $product->id,
                'serial_number' => 'SN-RENTAL-REQ-'.uniqid(),
                'status' => 'available',
            ]);

        return [$client, $product, $asset];
    });

    $this->post(route('commercial.rentals.store'), [
        'partner_id' => $client->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(7)->toDateString(),
        'allocation_mode' => 'specific',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 250, 'asset_ids' => [$asset->id]],
        ],
    ])->assertRedirect(route('commercial.rentals.index'));

    withTenant(function () use ($asset) {
        expect(
            CommercialDocument::query()
                ->where('type', 'rental')
                ->whereHas('commitments', fn ($q) => $q->where('asset_id', $asset->id))
                ->exists(),
        )->toBeTrue();
    });
});
