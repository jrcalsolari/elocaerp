<?php

declare(strict_types=1);

use App\Ai\Agents\AutomationStudioCopilotAgent;
use App\Ai\Agents\CockpitCopilotAgent;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CockpitContextResolver;
use App\Ai\Support\CockpitToolRegistry;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Tools\AutomationStudio\CreateAutomationAgentTool;
use App\Ai\Tools\AutomationStudio\CreateAutomationFlowTool;
use App\Ai\Tools\AutomationStudio\UpdateAutomationFlowTool;
use App\Models\AgentAutomation;
use App\Models\AiConversation;
use App\Services\Ai\AiPendingApprovalService;
use App\Services\Ai\ConversationCompactor;
use App\Services\Automation\AgentManagementService;
use App\Services\Automation\FlowManagementService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('registra o estúdio de automações para a GIA orquestrar', function () {
    $catalog = collect(app(ScreenAgentRegistry::class)->catalog())->pluck('key');

    expect($catalog)->toContain('automation-studio');

    $gia = (string) (new CockpitCopilotAgent(
        auth()->user(),
        AiConversation::query()->create([
            'user_id' => auth()->id(),
            'title' => 'Gia',
        ]),
        app(CockpitContextResolver::class),
        app(CockpitToolRegistry::class),
        app(ConversationCompactor::class),
    ))->instructions();

    expect($gia)->toContain('automation-studio');

    $studio = (string) (new AutomationStudioCopilotAgent(
        AiAssistantContext::fromArray(['route' => 'automation.agents.index']),
    ))->instructions();

    expect($studio)->toContain('CreateAutomationAgentTool')
        ->and($studio)->toContain('daily_at=06:30');
});

it('cria cargo e fluxo diário desligados, sem agenda inventada', function () {
    $agentTool = new CreateAutomationAgentTool(app(AgentManagementService::class));
    $instructions = 'Avisar o estoque que está abaixo do mínimo, citando produto, depósito e saldo. Não ajusta quantidade nem transfere.';

    expect($agentTool->shouldRequestApproval(new Request([
        'name' => 'Vigia de estoque',
        'instructions' => $instructions,
        'autonomy' => 'observe',
    ])))->not->toBeNull();

    $agentPayload = json_decode((string) $agentTool->handle(new Request([
        'name' => 'Vigia de estoque',
        'instructions' => $instructions,
        'autonomy' => 'observe',
    ])), true);

    expect($agentPayload['success'])->toBeTrue()
        ->and($agentPayload['enabled'])->toBeFalse();

    $flowTool = new CreateAutomationFlowTool(app(FlowManagementService::class));
    $flowPayload = json_decode((string) $flowTool->handle(new Request([
        'name' => 'Alerta da manhã',
        'agent_id' => $agentPayload['agent_id'],
        'daily_at' => '06:30',
    ])), true);

    $flow = AgentAutomation::query()->findOrFail($flowPayload['flow_id']);

    expect($flow->enabled)->toBeFalse()
        ->and($flow->agent_id)->toBe($agentPayload['agent_id'])
        ->and($flow->trigger_config['schedule']['daily_times'])->toBe(['06:30'])
        ->and($flow->trigger_config['schedule']['poll_minutes'])->toBeNull()
        ->and($flow->trigger_config['schedule']['weekly'])->toBeNull()
        ->and(collect($flow->flow_graph['nodes'])->firstWhere('type', 'agent')['agent_id'])->toBe($agentPayload['agent_id']);
});

it('cria cargo e fluxo numa só confirmação, com cartão em português', function () {
    $arguments = [
        'name' => 'Cobrador financeiro',
        'instructions' => 'Apontar títulos a receber vencidos há mais de 5 dias, com cliente, valor e vencimento, para o financeiro cobrar.',
        'autonomy' => 'observe',
        'flow_name' => 'Cobrança das oito',
        'daily_at' => '08:00',
    ];

    $preview = collect(app(AiPendingApprovalService::class)->enrichPendingApprovals([
        ['id' => 'a1', 'tool' => 'CreateAutomationAgentTool', 'arguments' => $arguments],
    ], null)[0]['preview'])->pluck('value', 'label');

    expect($preview->all())->toMatchArray([
        'Cargo' => 'Cobrador financeiro',
        'Autonomia' => 'Só apontar',
        'Fluxo' => 'Cobrança das oito',
        'Gatilho' => 'Todo dia às 08:00',
    ]);

    $payload = json_decode((string) (new CreateAutomationAgentTool(app(AgentManagementService::class)))->handle(new Request($arguments)), true);
    $flow = AgentAutomation::query()->findOrFail($payload['flow_id']);

    expect($flow->agent_id)->toBe($payload['agent_id'])
        ->and($flow->enabled)->toBeFalse()
        ->and($flow->trigger_config['schedule']['daily_times'])->toBe(['08:00'])
        ->and($payload['message'])->toContain('Cobrança das oito');
});

it('rejeita evento desconhecido e troca só o horário de um fluxo existente', function () {
    $agent = app(AgentManagementService::class)->createCustom([
        'name' => 'Cargo horário',
        'instructions' => 'Listar pendências do dia e avisar o time, sem alterar registros.',
        'autonomy' => 'observe',
    ], auth()->id());

    $flow = app(FlowManagementService::class)->create([
        'name' => 'Rotina das seis',
        'agent_id' => $agent->id,
        'enabled' => false,
        'trigger_config' => ['daily_at' => '06:30'],
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho'],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente', 'agent_id' => $agent->id],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'agent-1'],
            ],
        ],
    ], auth()->id());

    $create = new CreateAutomationFlowTool(app(FlowManagementService::class));
    $rejected = json_decode((string) $create->handle(new Request([
        'name' => 'Fluxo inválido',
        'agent_id' => $agent->id,
        'events' => ['nao.existe'],
    ])), true);

    expect($rejected['error'])->toContain('nao.existe')
        ->and(AgentAutomation::query()->where('name', 'Fluxo inválido')->exists())->toBeFalse();

    $update = new UpdateAutomationFlowTool(app(FlowManagementService::class));
    $updated = json_decode((string) $update->handle(new Request([
        'flow_id' => $flow->id,
        'daily_at' => '07:15',
    ])), true);

    $flow->refresh();

    expect($updated['success'])->toBeTrue()
        ->and($flow->enabled)->toBeFalse()
        ->and($flow->trigger_config['schedule']['daily_times'])->toBe(['07:15'])
        ->and($flow->name)->toBe('Rotina das seis');
});
