<?php

declare(strict_types=1);

use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Services\Automation\AgentCatalogInstaller;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
});

function catalogFlow(): AgentAutomation
{
    $agent = Agent::query()->where('catalog_key', 'conferente-vendas-locacao')->first()
        ?? Agent::query()->first();
    expect($agent)->not->toBeNull();

    return $agent->automations()->firstOrFail();
}

it('salva fluxo com blocos e condição', function (): void {
    $flow = catalogFlow();

    $payload = [
        'name' => 'Fluxo conferência',
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho', 'position' => ['x' => 100, 'y' => 40]],
                ['id' => 'if-1', 'type' => 'if', 'label' => 'Se', 'position' => ['x' => 100, 'y' => 180], 'filter' => ['missing_data' => true]],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente', 'position' => ['x' => 100, 'y' => 320], 'agent_id' => $flow->agent_id],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'if-1'],
                ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'yes'],
            ],
        ],
    ];

    $response = $this->put(route('automation.flows.update', $flow), $payload);

    $response->assertRedirect();
    $flow->refresh();

    expect($flow->name)->toBe('Fluxo conferência')
        ->and($flow->filter_config)->toMatchArray(['missing_data' => true])
        ->and($flow->flow_graph['nodes'])->toHaveCount(3);
});

it('rejeita fluxo sem ação executável', function (): void {
    $flow = catalogFlow();

    $response = $this->put(route('automation.flows.update', $flow), [
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho'],
            ],
            'edges' => [],
        ],
    ]);

    $response->assertSessionHasErrors('flow_graph');
});

it('rejeita bloco se sem ligacao na saida sim', function (): void {
    $flow = catalogFlow();

    $response = $this->put(route('automation.flows.update', $flow), [
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho'],
                ['id' => 'if-1', 'type' => 'if', 'label' => 'Filtro'],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente', 'agent_id' => $flow->agent_id],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'if-1'],
                ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'no'],
            ],
        ],
    ]);

    $response->assertSessionHasErrors('flow_graph');
});
