<?php

use App\Models\ServiceActivity;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('service activity store persists without nbs code', function () {
    actingAsTenantUser();

    $this->post(route('fiscal.service-activities.store'), [
        'description' => 'QA Atividade Persist',
        'service_code' => '99.99',
        'iss_rate' => 5,
        'iss_exigibility' => '1',
        'nbs_code' => '',
        'active' => true,
    ])->assertRedirect();

    $record = withTenant(fn () => ServiceActivity::query()->where('description', 'QA Atividade Persist')->first());

    expect($record)->not->toBeNull()
        ->and($record->service_code)->toBe('99.99')
        ->and($record->nbs_code)->toBeNull();
});

test('service activity edit modal returns the record', function () {
    actingAsTenantUser();

    $record = withTenant(fn () => ServiceActivity::query()->create([
        'description' => 'QA Atividade Modal',
        'service_code' => '88.88',
        'active' => true,
    ]));

    $this->get(route('fiscal.service-activities.index', [
        '_modal' => 'edit',
        '_record' => $record->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Fiscal/ServiceActivities/Index')
        ->where('modalProps.record.id', $record->id)
        ->where('modalProps.record.description', 'QA Atividade Modal')
        ->has('modalProps.nbsCodes'));
});

test('service activity search empty state returns no rows', function () {
    actingAsTenantUser();

    $this->get(route('fiscal.service-activities.index', ['search' => 'ZZZ-QA-EMPTY']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fiscal/ServiceActivities/Index')
            ->where('serviceActivities.total', 0)
            ->where('filters.search', 'ZZZ-QA-EMPTY'));
});
