<?php

declare(strict_types=1);

use App\Models\AgentAutomation;
use App\Models\AutomationFilterShortcut;
use App\Services\Automation\AgentCatalogInstaller;
use App\Support\Automation\AutomationFilterScopeRegistry;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
});

it('aceita atalho com escopo de parceiro', function (): void {
    $response = $this->post(route('automation.filter-shortcuts.store'), [
        'name' => 'Parceiro ativo',
        'scope' => 'partner',
        'kind' => 'fields',
        'tql' => 'name is not null',
    ]);

    $response->assertRedirect();

    $shortcut = AutomationFilterShortcut::query()->where('name', 'Parceiro ativo')->first();
    expect($shortcut)->not->toBeNull()
        ->and($shortcut->scope)->toBe('partner');
});

it('expõe dezenas de tabelas no catálogo de escopos', function (): void {
    expect(count(AutomationFilterScopeRegistry::validKeys()))->toBeGreaterThan(25);
});

it('atualiza gatilho do fluxo sem reenviar o grafo', function (): void {
    $flow = AgentAutomation::query()->first();
    expect($flow)->not->toBeNull();

    $response = $this->put(route('automation.flows.update', $flow), [
        'trigger_config' => [
            'events' => ['commercial.sale.updated'],
            'schedule' => ['mode' => 'simple', 'poll_minutes' => 15],
        ],
        'enabled' => true,
    ]);

    $response->assertRedirect();
    $flow->refresh();

    expect($flow->trigger_config['events'] ?? [])->toContain('commercial.sale.updated')
        ->and($flow->enabled)->toBeTrue();
});
