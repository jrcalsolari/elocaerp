<?php

use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Services\Automation\AgentCatalogInstaller;
use App\Support\Automation\FlowGraphAgentUsage;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
});

it('lista fluxos que referenciam o cargo no grafo e o vínculo primário', function () {
    $agent = Agent::query()->where('catalog_key', 'conferente-vendas')->firstOrFail();

    $extra = AgentAutomation::query()->create([
        'name' => 'Fluxo extra multi-agente',
        'enabled' => true,
        'agent_id' => null,
        'trigger_config' => ['events' => [], 'schedule' => ['mode' => 'simple', 'poll_minutes' => null, 'daily_times' => [], 'weekly' => null]],
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Quando'],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente', 'agent_id' => $agent->id],
            ],
            'edges' => [['from' => 'when-1', 'to' => 'agent-1']],
        ],
    ]);

    $flows = FlowGraphAgentUsage::flowsUsingAgent($agent->id);

    expect($flows)->not->toBeEmpty();
    expect(collect($flows)->pluck('id'))->toContain($extra->id);
    expect(collect($flows)->firstWhere('id', $extra->id)['enabled'])->toBeTrue();
});
