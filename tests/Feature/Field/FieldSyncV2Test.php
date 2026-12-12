<?php

use App\Enums\CommercialDocumentType;
use App\Enums\CommercialItemIntent;
use App\Enums\ControlMode;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('sync pull v2 retorna version e visits', function () {
    actingAsTenantUser();

    $this->getJson(route('api.field.sync.pull', ['mine' => 1]))
        ->assertOk()
        ->assertJsonPath('version', 2)
        ->assertJsonStructure(['cursor', 'visits', 'mobile_policy']);
});

test('sync pull v2 inclui assets quando solicitado', function () {
    actingAsTenantUser();

    $this->getJson(route('api.field.sync.pull', [
        'mine' => 1,
        'sections' => 'assets',
    ]))
        ->assertOk()
        ->assertJsonStructure(['assets']);
});

test('sync push aceita order_line offline', function () {
    $user = actingAsTenantUser();

    $payload = withTenant(function () use ($user) {
        $tech = FieldTechnician::query()->where('tenant_member_id', $user->id)->first();
        if ($tech === null) {
            $partner = Partner::query()->create([
                'legal_name' => 'Sync Tech',
                'name' => 'Sync Tech',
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
            'number' => 'OS-SYNC-LINE',
            'branch_id' => $branch->id,
        ]);
        $product = Product::query()->where('field_catalog', true)->first()
            ?? Product::query()->create([
                'name' => 'Peça sync',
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

    [$visit, $product] = $payload;

    $this->postJson(route('api.field.sync.push'), [
        'operations' => [[
            'kind' => 'order_line',
            'op_id' => 'test-op-line-1',
            'payload' => [
                'field_visit_id' => $visit->id,
                'product_id' => $product->id,
                'commercial_intent' => CommercialItemIntent::Sale->value,
                'quantity' => 2,
                'unit_price' => 10,
            ],
        ]],
    ])->assertOk()
        ->assertJsonPath('results.0.kind', 'order_line');

    expect(CommercialDocumentItem::query()->where('commercial_document_id', $visit->commercial_document_id)->count())->toBe(1);
});

test('mobile routing usage retorna quota', function () {
    actingAsTenantUser();

    $this->getJson(route('api.field.mobile.routing.usage'))
        ->assertOk()
        ->assertJsonStructure(['month', 'used', 'quota', 'remaining']);
});
