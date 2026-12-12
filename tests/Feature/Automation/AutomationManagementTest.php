<?php

declare(strict_types=1);

use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\AutomationFilterShortcut;
use App\Services\Automation\AgentCatalogInstaller;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
});

function defaultTriggerConfig(): array
{
    return [
        'events' => [],
        'schedule' => [
            'mode' => 'simple',
            'poll_minutes' => null,
            'daily_times' => [],
            'weekly' => null,
        ],
    ];
}

function createCustomAgent(): Agent
{
    test()->post(route('automation.agents.store'), [
        'name' => 'Agente exclusão',
        'instructions' => 'Testar exclusão e restauração de fluxo.',
        'autonomy' => 'fix',
    ])->assertRedirect();

    return Agent::query()->where('name', 'Agente exclusão')->firstOrFail();
}

function createCustomFlow(?Agent $agent = null): AgentAutomation
{
    $agent ??= createCustomAgent();

    test()->post(route('automation.flows.store'), [
        'name' => 'Fluxo teste UX',
        'trigger_config' => defaultTriggerConfig(),
    ])->assertRedirect();

    $flow = AgentAutomation::query()->where('name', 'Fluxo teste UX')->latest()->firstOrFail();

    test()->put(route('automation.flows.update', $flow), [
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho'],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente', 'agent_id' => $agent->id],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'agent-1'],
            ],
        ],
    ])->assertRedirect();

    return $flow->fresh();
}

it('não exclui agente do catálogo', function (): void {
    $agent = Agent::query()->whereNotNull('catalog_key')->first();
    expect($agent)->not->toBeNull();

    $response = $this->from(route('automation.agents.index'))
        ->delete(route('automation.agents.destroy', $agent));

    $response->assertRedirect(route('automation.agents.index'))
        ->assertSessionHasErrors(['agent']);
});

it('exclui agente customizado sem fluxo ligado', function (): void {
    $agent = createCustomAgent();

    $response = $this->delete(route('automation.agents.destroy', $agent));

    $response
        ->assertRedirect(route('automation.agents.index'))
        ->assertSessionHas('success');

    $this->assertSoftDeleted('agents', ['id' => $agent->id]);
});

it('restaura fluxo para o padrão', function (): void {
    $flow = createCustomFlow();

    $this->put(route('automation.flows.update', $flow), [
        'name' => 'Fluxo custom',
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho'],
                ['id' => 'notify-1', 'type' => 'notify', 'label' => 'Aviso', 'notify' => ['audience' => 'admins']],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'notify-1'],
            ],
        ],
    ])->assertRedirect();

    $response = $this->post(route('automation.flows.reset', $flow));

    $response
        ->assertRedirect()
        ->assertSessionHas('success')
        ->assertSessionHas('automation_agents_tab', 'flows');

    $nodes = $flow->fresh()->flow_graph['nodes'] ?? [];

    expect(collect($nodes)->pluck('type')->all())->toContain('agent');
});

it('bloqueia exclusão de atalho usado em fluxo', function (): void {
    $flow = createCustomFlow();
    $agentNode = collect($flow->flow_graph['nodes'] ?? [])->firstWhere('type', 'agent');
    $shortcut = AutomationFilterShortcut::query()->create([
        'name' => 'Meu atalho',
        'scope' => 'commercial_document',
        'kind' => 'fields',
        'tql' => 'number is not null',
        'preset_match' => 'any',
    ]);

    $this->put(route('automation.flows.update', $flow), [
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho'],
                [
                    'id' => 'if-1',
                    'type' => 'if',
                    'label' => 'Se',
                    'condition' => ['mode' => 'shortcut', 'shortcut_id' => $shortcut->id],
                ],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente', 'agent_id' => $agentNode['agent_id']],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'if-1'],
                ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'yes'],
            ],
        ],
    ])->assertRedirect();

    $response = $this->from(route('automation.agents.index'))
        ->delete(route('automation.filter-shortcuts.destroy', $shortcut));

    $response->assertRedirect(route('automation.agents.index'))
        ->assertSessionHasErrors(['delete']);

    expect(AutomationFilterShortcut::query()->find($shortcut->id))->not->toBeNull();
});

it('permite excluir atalho livre', function (): void {
    $shortcut = AutomationFilterShortcut::query()->create([
        'name' => 'Livre',
        'scope' => 'commercial_document',
        'kind' => 'fields',
        'tql' => 'number is not null',
        'preset_match' => 'any',
    ]);

    $response = $this->delete(route('automation.filter-shortcuts.destroy', $shortcut));

    $response
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(AutomationFilterShortcut::query()->find($shortcut->id))->toBeNull();
});
