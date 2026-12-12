<?php

use App\Models\FieldGpsPoint;
use App\Models\FieldTechnician;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado acessa telas de despacho Field', function () {
    actingAsTenantUser();

    $this->get(route('field.dispatch.calendar'))->assertOk();
    $this->get(route('field.dispatch.timeline'))->assertOk();
    $this->get(route('field.dispatch.map'))->assertOk();
});

test('mapa de despacho expõe última posição GPS dos colaboradores', function () {
    actingAsTenantUser();

    withTenant(function () {
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Rastreado',
                'name' => 'Rastreado',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);
        FieldGpsPoint::query()->create([
            'field_technician_id' => $technician->id,
            'latitude' => -23.5,
            'longitude' => -46.6,
            'recorded_at' => now(),
        ]);
    });

    $this->get(route('field.dispatch.map'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Field/Dispatch/Map')
            ->has('technicianLocations', 1)
            ->where('technicianLocations.0.latitude', -23.5)
            ->where('technicianLocations.0.technician_name', 'Rastreado'));

    $this->getJson(route('field.dispatch.technician-locations'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.latitude', -23.5);
});

test('export CSV de visitas responde com arquivo', function () {
    actingAsTenantUser();

    $response = $this->get(route('field.visits.export'));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');
});
