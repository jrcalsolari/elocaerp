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

test('web routing preview returns metrics with mocked osrm', function () {
    Http::fake([
        '*table/v1/*' => Http::response([
            'code' => 'Ok',
            'distances' => [[0, 1000], [1000, 0]],
            'durations' => [[0, 120], [120, 0]],
        ]),
        '*route/v1/*' => Http::response([
            'code' => 'Ok',
            'routes' => [[
                'distance' => 1500,
                'duration' => 180,
                'geometry' => ['coordinates' => [[-46.6, -23.5], [-46.61, -23.51]]],
                'legs' => [['distance' => 1500, 'duration' => 180, 'steps' => []]],
            ]],
        ]),
    ]);

    $user = actingAsTenantUser();

    $technicianId = withTenant(function () use ($user) {
        app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'routing', true);

        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Route Wizard Tech',
                'name' => 'Route Wizard Tech',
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
            'number' => 'OS-RTE',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        foreach ([[-23.55, -46.63], [-23.56, -46.64]] as $index => [$lat, $lng]) {
            FieldVisit::query()->create([
                'commercial_document_id' => $document->id,
                'sequence' => $index + 1,
                'status' => FieldVisitStatus::Scheduled->value,
                'responsible_technician_id' => $technician->id,
                'scheduled_at' => now(),
                'partner_address_id' => PartnerAddress::query()->create([
                    'partner_id' => Partner::query()->create([
                        'legal_name' => "Cliente R{$index}",
                        'name' => "Cliente R{$index}",
                        'type' => 'pf',
                        'is_customer' => true,
                        'status' => 'active',
                    ])->id,
                    'latitude' => $lat,
                    'longitude' => $lng,
                ])->id,
            ]);
        }

        return $technician->id;
    });

    $this->postJson(route('field.routing.preview'), [
        'date' => now()->toDateString(),
        'technician_id' => $technicianId,
    ])
        ->assertOk()
        ->assertJsonStructure([
            'suggested_order',
            'metrics' => ['engine', 'total_distance_m'],
            'usage' => ['used', 'quota'],
        ]);
});
