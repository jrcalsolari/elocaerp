<?php

declare(strict_types=1);

use App\Ai\Agents\WorkflowAutomationAgent;
use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Models\User;
use App\Services\Automation\AutomationToolRegistry;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Contracts\Tool;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('registra ferramentas de consulta para cargo Observe', function () {
    $user = User::query()->where('is_master', true)->firstOrFail();

    $agent = Agent::query()->create([
        'name' => 'Observe',
        'instructions' => 'x',
        'autonomy' => AgentAutonomy::Observe,
        'enabled' => true,
    ]);

    $tools = app(AutomationToolRegistry::class)->toolsFor($user, $agent, AgentAutonomy::Observe, null, null, null);
    $names = collect($tools)->map(fn (Tool $tool) => class_basename($tool))->all();

    expect($names)->toContain('GetCatalogAgentFactsTool')
        ->and($names)->toContain('GetAutomationTriggerContextTool')
        ->and($names)->toContain('GetCommercialDocumentPartiesTool')
        ->and($names)->toContain('ListCustomerCommercialDocumentsTool')
        ->and($names)->toContain('QueryCommercialDocumentsTool')
        ->and($names)->not->toContain('SetCommercialDocumentPartyTool')
        ->and($names)->not->toContain('DelegateToScreenAgentForAutomationTool');
});

it('inclui delegação a agentes de tela quando autonomia Fix', function () {
    $user = User::query()->where('is_master', true)->firstOrFail();

    $agent = Agent::query()->create([
        'name' => 'Fix',
        'instructions' => 'x',
        'autonomy' => AgentAutonomy::Fix,
        'enabled' => true,
    ]);

    $tools = app(AutomationToolRegistry::class)->toolsFor($user, $agent, AgentAutonomy::Fix, null, null, null);
    $names = collect($tools)->map(fn (Tool $tool) => class_basename($tool))->all();

    expect($names)->toContain('SetCommercialDocumentPartyTool')
        ->and($names)->toContain('DelegateToScreenAgentForAutomationTool');
});

it('WorkflowAutomationAgent implementa HasTools com cockpit', function () {
    $user = User::query()->where('is_master', true)->firstOrFail();
    $agent = Agent::query()->create([
        'name' => 'Teste tools',
        'instructions' => 'Missão de teste.',
        'autonomy' => AgentAutonomy::Observe,
        'enabled' => true,
    ]);

    $workflow = new WorkflowAutomationAgent($agent, $user, null);
    $names = collect(iterator_to_array($workflow->tools()))
        ->map(fn (Tool $tool) => class_basename($tool))
        ->all();

    expect($names)->toContain('GetCockpitDrilldownTool');
});
