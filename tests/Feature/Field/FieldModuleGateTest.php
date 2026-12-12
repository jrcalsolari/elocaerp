<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FieldVisitStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('roteirização exige módulo routing contratado', function () {
    actingAsTenantUser();

    [$technicianId] = withTenant(function () {
        app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'routing', false);

        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Route Tech',
                'name' => 'Route Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);

        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-ROUTE-1',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ]);

        return [$technician->id];
    });

    $this->post(route('field.dispatch.optimize'), [
        'technician_id' => $technicianId,
        'date' => now()->toDateString(),
    ])->assertForbidden();
});
