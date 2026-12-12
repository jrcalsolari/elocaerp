<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Mail\FieldQuotationSharedMail;
use App\Models\CommercialDocument;
use App\Models\FieldGpsPoint;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Models\Product;
use App\Reports\ReportRunner;
use App\Services\Field\FieldVisitPostCompletionService;
use App\Services\Field\FieldVisitTraveledKmService;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldSatisfactionSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function ensureFieldTechnicianForUser($user): FieldTechnician
{
    return withTenant(function () use ($user) {
        $tech = FieldTechnician::query()->where('tenant_member_id', $user->id)->first();
        if ($tech !== null) {
            return $tech;
        }

        $partner = Partner::query()->create([
            'legal_name' => 'Tech Auvo',
            'name' => 'Tech Auvo',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        return FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
    });
}

test('auvo h1 mobile pause reasons and base point', function () {
    $user = actingAsTenantUser();
    ensureFieldTechnicianForUser($user);

    $this->getJson(route('api.field.mobile.pause-reasons.index'))
        ->assertOk()
        ->assertJsonStructure(['data' => [['code', 'label']]]);

    $this->patchJson(route('api.field.mobile.me.base-point'), [
        'base_latitude' => -23.55,
        'base_longitude' => -46.63,
        'base_location_label' => 'Base casa',
    ])->assertOk()
        ->assertJsonPath('data.base_location_label', 'Base casa');
});

test('auvo h1 manager summary and km report', function () {
    actingAsTenantUser();

    $this->getJson(route('api.field.mobile.manager.summary'))
        ->assertOk()
        ->assertJsonStructure(['data' => ['date', 'technicians']]);

    $runner = app(ReportRunner::class);
    $result = $runner->run('campo.km_rodado', [
        'date_from' => now()->subMonth()->toDateString(),
        'date_to' => now()->toDateString(),
    ]);

    expect($result->rows)->toBeArray();
});

test('auvo h1 traveled km persisted from gps window', function () {
    $user = actingAsTenantUser();
    $tech = ensureFieldTechnicianForUser($user);

    withTenant(function () use ($tech) {
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-KM',
        ]);
        $visit = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'responsible_technician_id' => $tech->id,
            'status' => 'in_progress',
            'scheduled_at' => now()->subHour(),
        ]);

        FieldGpsPoint::query()->create([
            'field_technician_id' => $tech->id,
            'latitude' => -23.5500,
            'longitude' => -46.6300,
            'recorded_at' => now()->subMinutes(30),
        ]);
        FieldGpsPoint::query()->create([
            'field_technician_id' => $tech->id,
            'latitude' => -23.5600,
            'longitude' => -46.6400,
            'recorded_at' => now()->subMinutes(20),
        ]);

        app(FieldVisitTraveledKmService::class)->persistEstimate($visit);
        $visit->refresh();

        expect($visit->traveled_km)->not->toBeNull();
        expect((float) $visit->traveled_km)->toBeGreaterThan(0);
    });
});

test('auvo h1 quotation send queues mail', function () {
    Mail::fake();
    $user = actingAsTenantUser();

    $tech = ensureFieldTechnicianForUser($user);

    [$quotationId] = withTenant(function () use ($tech) {
        $customer = Partner::query()->create([
            'legal_name' => 'Cliente Orç',
            'name' => 'Cliente Orç',
            'type' => 'pf',
            'is_client' => true,
            'status' => 'active',
            'email' => 'cliente-orc@example.test',
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-Q',
        ]);
        $document->parties()->create(['partner_id' => $customer->id, 'role' => 'customer']);
        $visit = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'responsible_technician_id' => $tech->id,
            'status' => 'scheduled',
            'scheduled_at' => now(),
        ]);
        $product = Product::query()->where('field_catalog', true)->first()
            ?? Product::query()->create([
                'name' => 'Serviço campo',
                'is_service' => true,
                'status' => 'active',
                'control_mode' => ControlMode::Service,
                'field_catalog' => true,
            ]);
        $quotation = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Quotation,
            'status' => 'draft',
            'number' => 'ORC-1',
            'parent_id' => $document->id,
            'total' => 100,
        ]);

        return [$quotation->id, $visit->id, $product->id];
    });

    $this->postJson(route('api.field.mobile.quotations.send', $quotationId), [
        'email' => 'cliente-orc@example.test',
    ])->assertOk();

    Mail::assertQueued(FieldQuotationSharedMail::class);
});

test('auvo h1 post completion respects satisfaction settings', function () {
    Mail::fake();
    $user = actingAsTenantUser();
    $tech = ensureFieldTechnicianForUser($user);

    withTenant(function () use ($tech) {
        app(TenantSettingService::class)->set(FieldSatisfactionSettings::SETTING_KEY, [
            'enabled' => false,
        ]);
        $customer = Partner::query()->create([
            'legal_name' => 'Cliente Sat',
            'name' => 'Cliente Sat',
            'type' => 'pf',
            'is_client' => true,
            'status' => 'active',
            'email' => 'sat@example.test',
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-SAT',
        ]);
        $document->parties()->create(['partner_id' => $customer->id, 'role' => 'customer']);
        $visit = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'responsible_technician_id' => $tech->id,
            'status' => 'completed',
            'scheduled_at' => now(),
        ]);

        app(FieldVisitPostCompletionService::class)->handle($visit);
    });

    Mail::assertNothingQueued();
});
