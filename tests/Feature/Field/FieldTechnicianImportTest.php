<?php

use App\Models\FieldTechnician;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('importa colaborador de campo por documento do funcionário', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->create([
        'legal_name' => 'Func Import Field',
        'name' => 'Func Import Field',
        'type' => 'pf',
        'document' => '52998224725',
        'is_employee' => true,
        'status' => 'active',
    ]));

    $key = 'demo/incoming/'.Str::uuid().'/field-techs.csv';
    Storage::disk(config('filesystems.temporary_disk'))->put($key, "documento,tecnico,licenca\n529.982.247-25,sim,1\n");

    $this->post(route('imports.store', 'partners.employees'), ['key' => $key, 'name' => 'field-techs.csv'])->assertSessionHasNoErrors();
    $run = session('import_run');

    $this->put(route('imports.update', $run['id']), [
        'sheet' => $run['sheet'],
        'header_row' => 1,
        'column_map' => ['documento' => 'document', 'tecnico' => 'is_field_technician', 'licenca' => 'field_technician.license_active'],
        'options' => ['mode' => 'update_only', 'match_key' => 'document', 'fk_policies' => []],
    ])->assertSessionHasNoErrors();

    expect(session('import_run'))->toMatchArray(['error_count' => 0])
        ->and(session('import_run')['summary']['updated'])->toBe(1);

    $this->post(route('imports.commit', $run['id']))->assertSessionHasNoErrors();

    withTenant(function () use ($partner) {
        $technician = FieldTechnician::query()->where('partner_id', $partner->id)->first();
        expect($technician)->not->toBeNull()
            ->and($technician->license_active)->toBeTrue();
    });
});
