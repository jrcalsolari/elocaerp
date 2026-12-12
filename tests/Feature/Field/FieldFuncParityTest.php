<?php

use App\Enums\ControlMode;
use App\Models\FieldTechnician;
use App\Models\Partner;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('pending tasks and storage requests api', function () {
    actingAsTenantUser();

    $this->getJson(route('api.field.mobile.pending-tasks.index'))->assertOk()->assertJsonStructure([
        'data' => ['visits', 'pendings'],
    ]);

    $this->getJson(route('api.field.mobile.storage-requests.index'))->assertOk();
});

test('storage request create and deliver', function () {
    $user = actingAsTenantUser();

    $product = withTenant(function () use ($user) {
        $tech = FieldTechnician::query()->where('tenant_member_id', $user->id)->first();
        if ($tech === null) {
            $partner = Partner::query()->create([
                'legal_name' => 'SR Tech',
                'name' => 'SR Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ]);
            FieldTechnician::query()->create([
                'partner_id' => $partner->id,
                'tenant_member_id' => $user->id,
                'license_active' => true,
            ]);
        }

        return Product::query()->where('field_catalog', true)->first()
            ?? Product::query()->create([
                'name' => 'Peça req',
                'is_service' => false,
                'status' => 'active',
                'control_mode' => ControlMode::QuantityTracked,
                'tracks_stock' => true,
                'field_catalog' => true,
            ]);
    });

    $create = $this->postJson(route('api.field.mobile.storage-requests.store'), [
        'product_id' => $product->id,
        'quantity' => 2,
    ])->assertCreated();

    $id = $create->json('data.id');
    $this->postJson(route('api.field.mobile.storage-requests.deliver', $id))
        ->assertOk()
        ->assertJsonPath('data.status', 'delivered');
});
