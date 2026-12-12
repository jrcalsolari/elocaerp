<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FieldVisitStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldGpsPoint;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Models\Tenant;
use App\Services\Field\FieldPublicLinkService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('página pública de tracking exibe mapa e headline a caminho', function () {
    actingAsTenantUser();

    $token = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $address = PartnerAddress::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Cliente Public',
                'name' => 'Cliente Public',
                'type' => 'pf',
                'status' => 'active',
            ])->id,
            'street' => 'Av. Brasil',
            'city' => 'Curitiba',
            'state' => 'PR',
            'latitude' => -25.4284,
            'longitude' => -49.2733,
        ]);
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Tech Public',
                'name' => 'Tech Public',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);
        FieldGpsPoint::query()->create([
            'field_technician_id' => $technician->id,
            'latitude' => -25.43,
            'longitude' => -49.27,
            'recorded_at' => now(),
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-PUBLIC-TRK',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'partner_address_id' => $address->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::EnRoute->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ]);

        return app(FieldPublicLinkService::class)->create($document, 'tracking', now()->addDays(7))->token;
    });

    tenancy()->initialize(Tenant::query()->find('demo'));

    $this->get(route('field.public.show', $token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Field/Public/Tracking')
            ->where('headline', 'O técnico está a caminho.')
            ->where('live', true)
            ->has('technicianLocation.latitude')
            ->has('technicianTrail', 1)
            ->where('serviceOrder.number', 'OS-PUBLIC-TRK')
            ->has('serviceOrder.visits', 1)
            ->where('serviceOrder.visits.0.status', FieldVisitStatus::EnRoute->value)
            ->has('token')
        );

    $this->getJson(route('field.public.tracking-status', $token))
        ->assertOk()
        ->assertJsonPath('headline', 'O técnico está a caminho.')
        ->assertJsonPath('live', true)
        ->assertJsonPath('serviceOrder.number', 'OS-PUBLIC-TRK')
        ->assertJsonCount(1, 'technicianTrail')
        ->assertJsonStructure(['refreshed_at', 'live', 'technicianLocation', 'technicianTrail', 'serviceOrder']);
});
