<?php

use App\Models\FieldTechnician;
use App\Models\Partner;
use App\Models\Tenant;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('field:sync-license-snapshots grava contagem no tenant master', function () {
    withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Snap Tech',
            'name' => 'Snap Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        FieldTechnician::query()->updateOrCreate(
            ['partner_id' => $partner->id],
            ['license_active' => true],
        );
    });

    $this->artisan('field:sync-license-snapshots', ['--tenant' => 'demo'])
        ->assertSuccessful();

    $tenant = Tenant::query()->find('demo');
    expect($tenant->field_license_active_snapshot)->toBeGreaterThan(0);
    expect($tenant->field_license_snapshot_at)->not->toBeNull();
});
