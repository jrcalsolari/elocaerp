<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Models\Product;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldMobilePolicy;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('mobile parity endpoints respond for technician', function () {
    actingAsTenantUser();

    $this->getJson(route('api.field.mobile.quotations.index'))->assertOk();
    $this->getJson(route('api.field.mobile.vehicles.index'))->assertOk();
    $this->getJson(route('api.field.mobile.tickets.index'))->assertOk();
    $this->getJson(route('api.field.mobile.storage.movements'))->assertOk();
});

test('mobile order line store on visit', function () {
    $user = actingAsTenantUser();

    [$visit, $product] = withTenant(function () use ($user) {
        $tech = FieldTechnician::query()->where('tenant_member_id', $user->id)->first();
        if ($tech === null) {
            $partner = Partner::query()->create([
                'legal_name' => 'Line Tech',
                'name' => 'Line Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ]);
            $tech = FieldTechnician::query()->create([
                'partner_id' => $partner->id,
                'tenant_member_id' => $user->id,
                'license_active' => true,
            ]);
        }
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-LINE-API',
            'branch_id' => $branch->id,
        ]);
        $product = Product::query()->where('field_catalog', true)->first()
            ?? Product::query()->create([
                'name' => 'Peça API',
                'is_service' => false,
                'status' => 'active',
                'control_mode' => ControlMode::QuantityTracked,
                'tracks_stock' => true,
                'field_catalog' => true,
            ]);
        $visit = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'responsible_technician_id' => $tech->id,
            'status' => 'scheduled',
            'scheduled_at' => now(),
        ]);

        return [$visit, $product];
    });

    $this->postJson(route('api.field.visits.order-lines.store', $visit), [
        'product_id' => $product->id,
        'commercial_intent' => 'sale',
        'quantity' => 2,
        'unit_price' => 10,
    ])->assertCreated()
        ->assertJsonPath('data.quantity', 2);

    $this->getJson(route('api.field.visits.order-lines.index', $visit))
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

test('mobile customer create respects policy', function () {
    $user = actingAsTenantUser();

    withTenant(function () {
        app(TenantSettingService::class)->set(FieldMobilePolicy::SETTING_KEY, array_merge(
            FieldMobilePolicy::defaults(),
            ['allow_create_customer' => true],
        ));
    });

    withTenant(function () use ($user) {
        if (FieldTechnician::query()->where('tenant_member_id', $user->id)->doesntExist()) {
            $partner = Partner::query()->create([
                'legal_name' => 'Tech',
                'name' => 'Tech',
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
    });

    $this->postJson(route('api.field.mobile.customers.store'), [
        'name' => 'Cliente Mobile FC',
        'city' => 'São Paulo',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Cliente Mobile FC');
});
