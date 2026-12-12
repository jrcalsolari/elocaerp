<?php

use App\Services\Cockpit\Tabs\ServiceOrderCockpitTab;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('aba O.S. expõe widgets de prazo, prioridade e gráficos', function () {
    actingAsTenantUser();

    $payload = withTenant(fn () => app(ServiceOrderCockpitTab::class)->metrics());

    expect($payload['tabId'])->toBe('os')
        ->and($payload['widgets'])->not->toBeEmpty()
        ->and(collect($payload['widgets'])->pluck('key'))->toContain('deadline_overdue', 'priority_low')
        ->and($payload['charts'])->not->toBeEmpty();
});
