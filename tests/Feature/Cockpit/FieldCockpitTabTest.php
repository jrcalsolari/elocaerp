<?php

use App\Services\Cockpit\Tabs\FieldCockpitTab;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('aba Campo expõe widgets de agenda, execução e gráficos', function () {
    $payload = withTenant(fn () => app(FieldCockpitTab::class)->metrics());

    expect($payload['tabId'])->toBe('campo')
        ->and($payload['widgets'])->not->toBeEmpty()
        ->and(collect($payload['widgets'])->pluck('key'))->toContain(
            'field_visits_today',
            'field_visits_overdue',
            'field_sla_risk',
            'field_visits_completed_today',
        )
        ->and($payload['charts'])->not->toBeEmpty()
        ->and(count($payload['charts']))->toBeGreaterThanOrEqual(8);
});
