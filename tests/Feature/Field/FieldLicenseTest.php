<?php

use App\Models\FieldTechnician;
use App\Models\Partner;
use App\Services\Field\FieldLicenseService;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('FieldLicenseService respeita limite configurado', function () {
    withTenant(function () {
        app(TenantSettingService::class)->set(FieldLicenseService::SETTING_MAX_LICENSES, 1);

        $partner = Partner::query()->where('is_employee', true)->first()
            ?? Partner::query()->create([
                'legal_name' => 'Colaborador Campo Teste',
                'name' => 'Colaborador Campo Teste',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ]);
        FieldTechnician::query()->updateOrCreate(
            ['partner_id' => $partner->id],
            ['license_active' => true],
        );

        expect(fn () => app(FieldLicenseService::class)->assertCanActivateLicense())
            ->toThrow(InvalidArgumentException::class);
    });
});
