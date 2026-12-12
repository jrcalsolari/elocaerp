<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FieldVisitStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function fakeOsrmRouteResponse(): array
{
    return [
        'code' => 'Ok',
        'routes' => [
            [
                'geometry' => [
                    'coordinates' => [
                        [-46.63, -23.55],
                        [-46.64, -23.56],
                    ],
                ],
                'legs' => [
                    [
                        'distance' => 1200,
                        'duration' => 180,
                        'steps' => [
                            ['maneuver' => ['instruction' => 'Siga em frente']],
                        ],
                    ],
                ],
                'distance' => 1200,
                'duration' => 180,
            ],
        ],
    ];
}

test('API mobile agenda suggest-optimize exige módulo routing', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'routing', false);

        FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Agenda Route Tech',
                'name' => 'Agenda Route Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
    });

    $this->postJson(route('api.field.mobile.agenda.suggest-optimize'), [
        'date' => now()->toDateString(),
    ])->assertStatus(422);
});

test('API mobile agenda suggest-optimize retorna ordem sugerida', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'routing', true);

        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Suggest Tech',
                'name' => 'Suggest Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-SUG',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 2,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
            'partner_address_id' => PartnerAddress::query()->create([
                'partner_id' => Partner::query()->create([
                    'legal_name' => 'Cliente S1',
                    'name' => 'Cliente S1',
                    'type' => 'pf',
                    'is_customer' => true,
                    'status' => 'active',
                ])->id,
                'latitude' => -23.55,
                'longitude' => -46.63,
            ])->id,
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now()->addHour(),
            'partner_address_id' => PartnerAddress::query()->create([
                'partner_id' => Partner::query()->create([
                    'legal_name' => 'Cliente S2',
                    'name' => 'Cliente S2',
                    'type' => 'pf',
                    'is_customer' => true,
                    'status' => 'active',
                ])->id,
                'latitude' => -23.56,
                'longitude' => -46.64,
            ])->id,
        ]);
    });

    $this->postJson(route('api.field.mobile.agenda.suggest-optimize'), [
        'date' => now()->toDateString(),
    ])
        ->assertOk()
        ->assertJsonStructure([
            'date',
            'current_order',
            'suggested_order',
            'changed',
            'metrics' => ['stops', 'with_coords'],
        ])
        ->assertJsonPath('metrics.stops', 2)
        ->assertJsonPath('metrics.with_coords', 2);
});

test('API mobile agenda apply-optimize exige allow_reorder_agenda', function () {
    $user = actingAsTenantUser();

    $visitIds = withTenant(function () use ($user) {
        app(TenantSettingService::class)->set('field.mobile.allow_reorder_agenda', false);

        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Apply Tech',
                'name' => 'Apply Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-APPLY',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $a = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ])->id;
        $b = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 2,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now()->addHour(),
        ])->id;

        return [$a, $b];
    });

    $this->postJson(route('api.field.mobile.agenda.apply-optimize'), [
        'date' => now()->toDateString(),
        'visit_ids' => array_reverse($visitIds),
    ])->assertStatus(422);
});

test('API mobile route day retorna geometria com OSRM fake', function () {
    Http::fake([
        'router.project-osrm.org/*' => Http::response(fakeOsrmRouteResponse(), 200),
    ]);

    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Day Route Tech',
                'name' => 'Day Route Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-DAY',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
            'partner_address_id' => PartnerAddress::query()->create([
                'partner_id' => Partner::query()->create([
                    'legal_name' => 'Cliente D1',
                    'name' => 'Cliente D1',
                    'type' => 'pf',
                    'is_customer' => true,
                    'status' => 'active',
                ])->id,
                'latitude' => -23.55,
                'longitude' => -46.63,
            ])->id,
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 2,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now()->addHour(),
            'partner_address_id' => PartnerAddress::query()->create([
                'partner_id' => Partner::query()->create([
                    'legal_name' => 'Cliente D2',
                    'name' => 'Cliente D2',
                    'type' => 'pf',
                    'is_customer' => true,
                    'status' => 'active',
                ])->id,
                'latitude' => -23.56,
                'longitude' => -46.64,
            ])->id,
        ]);
    });

    $this->getJson(route('api.field.mobile.route.day', ['date' => now()->toDateString()]))
        ->assertOk()
        ->assertJsonStructure([
            'date',
            'visit_ids',
            'legs',
            'coordinates',
            'total_distance_m',
            'total_duration_s',
        ])
        ->assertJsonPath('total_distance_m', 1200);
});
