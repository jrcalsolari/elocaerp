<?php

use App\Automation\Catalog\DefaultAgentsCatalog;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Services\Automation\AgentCatalogInstaller;
use App\Services\Automation\Agents\AgentInstructionClassifier;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('instala agentes padrão com fluxos desligados uma única vez', function () {
    // DemoTenantSeeder / TenantBootstrapSeeder já rodam AgentCatalogInstaller.
    expect(Agent::query()->count())->toBeGreaterThanOrEqual(count(DefaultAgentsCatalog::agents()));
    expect(AgentAutomation::query()->where('enabled', true)->count())->toBe(0);

    $installer = app(AgentCatalogInstaller::class);

    expect($installer->installMissing())->toBe(0);

    AgentAutomation::query()->whereIn(
        'agent_id',
        Agent::query()->whereNotNull('catalog_key')->pluck('id'),
    )->forceDelete();
    Agent::query()->whereNotNull('catalog_key')->forceDelete();

    expect($installer->installMissing())->toBe(count(DefaultAgentsCatalog::agents()));
    expect($installer->installMissing())->toBe(0);
    expect(AgentAutomation::query()->where('enabled', true)->count())->toBe(0);
});
it('repara blocos de agente sem agent_id nos fluxos de catálogo', function () {
    $agent = Agent::query()->where('catalog_key', 'chamado-sem-atualizacao')->firstOrFail();
    $automation = $agent->automations()->firstOrFail();
    $graph = is_array($automation->flow_graph) ? $automation->flow_graph : ['nodes' => [], 'edges' => []];

    foreach ($graph['nodes'] ?? [] as $index => $node) {
        if (($node['type'] ?? '') === 'agent') {
            $graph['nodes'][$index]['agent_id'] = null;
        }
    }

    $automation->update(['flow_graph' => $graph]);

    expect(app(AgentCatalogInstaller::class)->repairCatalogAutomationAgentNodes())->toBe(1);

    $automation->refresh();
    $agentNode = collect($automation->flow_graph['nodes'] ?? [])->first(fn ($node) => ($node['type'] ?? '') === 'agent');

    expect($agentNode['agent_id'] ?? null)->toBe($agent->id);
});

it('classifica instruções com sinal de internet', function () {
    actingAsTenantUser();

    $classifier = app(AgentInstructionClassifier::class);

    $result = $classifier->classify('Consulte o site da transportadora para ver o prazo.');

    expect($result['internet_access'])->toBeTrue();
});
