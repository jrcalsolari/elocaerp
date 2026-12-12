<?php

use App\Models\Tenant;
use App\Services\Field\FieldLicenseService;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('teto master da plataforma limita maxLicenses do tenant', function () {
    Tenant::query()->where('id', 'demo')->update(['field_max_technician_licenses' => 3]);

    withTenant(function () {
        app(TenantSettingService::class)->set(FieldLicenseService::SETTING_MAX_LICENSES, 10);

        expect(app(FieldLicenseService::class)->maxLicenses())->toBe(3);
        expect(app(FieldLicenseService::class)->masterMaxLicenses())->toBe(3);
    });

    Tenant::query()->where('id', 'demo')->update(['field_max_technician_licenses' => null]);
});
