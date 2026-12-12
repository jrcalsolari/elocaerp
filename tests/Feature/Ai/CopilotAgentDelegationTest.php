<?php

use App\Ai\Agents\WorkflowAutomationAgent;
use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\CapabilityAugmentedAgent;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\CopilotCapabilityRegistry;
use App\Ai\Capabilities\Integration\AgentProposal;
use App\Ai\Capabilities\Integration\ApplyAgentProposalTool;
use App\Ai\Capabilities\Probes\ProbeRegistry;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Automation\RunMonitoringChecksTool;
use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\AgentRun;
use App\Models\AiConversation;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Role;
use App\Models\TenantMember;
use App\Models\User;
use App\Services\Automation\AgentCatalogInstaller;
use App\Services\Automation\AgentCompatibilityMatcher;
use App\Services\Automation\AutomationAgentExecutor;
use App\Services\Automation\AutomationToolRegistry;
use App\Services\Tenancy\TenantMemberSyncService;
use App\Support\Organization\LocationAccess;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
    config(['automation.sync_manual_runs' => true, 'ai_capabilities.probe_cache_seconds' => 0]);
});

function delegationScope(string $route): CapabilityScope
{
    return CapabilityScope::fromContext(AiAssistantContext::fromArray(['route' => $route]));
}

/**
 * @return array<string, mixed>
 */
function newAgentProposal(array $overrides = []): array
{
    return array_replace_recursive([
        'mode' => 'create',
        'agent' => [
            'name' => 'Vigia de visitas atrasadas',
            'instructions' => 'Todo dia, liste as visitas de campo agendadas no passado que não foram iniciadas e avise o responsável pelo despacho.',
            'autonomy' => 'observe',
        ],
        'flow' => ['kind' => 'recurring', 'name' => 'Visitas atrasadas toda manhã', 'trigger' => ['daily_at' => '07:30']],
        'classification' => 'alert',
        'summary' => 'Avisa o despacho das visitas atrasadas.',
        'limitations' => [],
        'source' => ['probe_ref' => 'field.overdue_visits', 'title' => 'Visitas agendadas não iniciadas'],
    ], $overrides);
}

function userWithPermissions(string $roleName, array $permissions): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'is_master' => false]);
    tenant()->users()->syncWithoutDetaching([$user->id]);
    app(TenantMemberSyncService::class)->upsertForTenant(tenant()->getKey(), $user);
    $role = Role::query()->firstOrCreate(['name' => $roleName, 'guard_name' => 'web'], ['id' => (string) Str::uuid()]);
    $role->syncPermissions($permissions);
    $user->syncRoles([$role->name]);

    return $user;
}

test('reaproveitar vem primeiro: o agente de catálogo do problema lidera a busca', function () {
    $candidates = app(AgentCompatibilityMatcher::class)->match(delegationScope('financial.titles.receivable'), 'cobrar clientes com títulos vencidos', 'financial.overdue_titles');

    expect($candidates)->not->toBeEmpty()
        ->and($candidates[0]['catalog_key'])->toBe('cobrador')
        ->and($candidates[0]['reasons'])->not->toBeEmpty()
        ->and($candidates[0])->toHaveKey('flows');
});

test('busca entende variações das palavras e o assunto da tela, sem casar por um termo genérico', function () {
    $candidates = app(AgentCompatibilityMatcher::class)->match(delegationScope('field.visits.index'), 'Revisar agora as visitas atrasadas e me dar um resumo');

    expect($candidates[0]['catalog_key'])->toBe('os-campo-pendente')
        ->and(collect($candidates)->pluck('catalog_key'))->not->toContain('chamados-sem-responsavel');
});

test('proposta não promete mais do que o agente faz', function () {
    $observe = AgentProposal::normalize(newAgentProposal(['classification' => 'prevent']));
    $scheduled = AgentProposal::normalize(newAgentProposal(['classification' => 'prevent', 'agent' => ['autonomy' => 'fix']]));
    $invalid = AgentProposal::normalize(newAgentProposal(['flow' => ['trigger' => ['daily_at' => '99:99']]]));

    expect($observe['classification'])->toBe('alert')
        ->and($observe['limitations'])->toContain('O agente só observa e avisa: ele não corrige nem impede o problema.')
        ->and($scheduled['classification'])->toBe('correct_with_approval')
        ->and(implode(' ', $scheduled['limitations']))->toContain('detecta depois')
        ->and($invalid)->toBeString();
});

test('ferramentas da Central ficam na seção de integração e o "nunca mais" só como botão', function () {
    $panel = app(CopilotCapabilityRegistry::class)->forPanel(auth()->user(), AiAssistantContext::fromArray(['route' => 'field.visits.index']));
    $delegate = collect($panel['all'])->firstWhere('key', 'delegate_to_agent');
    $prevent = collect($panel['all'])->firstWhere('key', 'prevent_recurrence');

    expect($delegate['available'])->toBeTrue()
        ->and($delegate['section'])->toBe('integration')
        ->and($prevent['section'])->toBe('contextual')
        ->and(collect($panel['featured'])->pluck('key'))->not->toContain('delegate_to_agent', 'prevent_recurrence');

    $this->actingAs(userWithPermissions('sem-central', ['ai.use', 'field.visits.view']));
    $denied = app(CopilotCapabilityRegistry::class)->forPanel(auth()->user(), AiAssistantContext::fromArray(['route' => 'field.visits.index']));

    expect(collect($denied['all'])->firstWhere('key', 'prevent_recurrence')['available'])->toBeFalse();

    $this->postJson(route('ai.chat.capabilities.run', 'prevent_recurrence'), [
        'context' => ['route' => 'field.visits.index'],
        'input' => ['title' => 'Visitas atrasadas'],
    ])->assertForbidden();
});

test('"nunca mais" propõe, pede confirmação e só então cria agente e fluxo desligados', function () {
    $proposal = newAgentProposal();

    CapabilityAugmentedAgent::fake([
        new ToolCall('call_1', 'FindCompatibleAgentsTool', ['request' => 'visitas atrasadas', 'probe_ref' => 'field.overdue_visits']),
        new ToolCall('call_2', 'PresentCopilotResultTool', ['blocks' => json_encode([['type' => 'agent_proposal', ...$proposal]])]),
        new ToolCall('call_3', 'ApplyAgentProposalTool', ['proposal' => json_encode($proposal)]),
    ]);
    $agentsBefore = Agent::query()->count();

    $response = $this->postJson(route('ai.chat.capabilities.run', 'prevent_recurrence'), [
        'context' => ['route' => 'field.visits.index'],
        'input' => ['title' => 'Visitas agendadas não iniciadas', 'probe_ref' => 'field.overdue_visits'],
    ])->assertOk();

    $conversation = AiConversation::query()->findOrFail($response->json('conversation.id'));
    $block = collect($conversation->messages()->where('role', 'assistant')->latest()->first()->metadata['blocks'] ?? [])->firstWhere('type', 'agent_proposal');

    expect($block['classification'])->toBe('alert')
        ->and($conversation->pending_approvals[0]['tool'])->toBe('ApplyAgentProposalTool')
        ->and(collect($conversation->pending_approvals[0]['preview'])->firstWhere('label', 'Agente')['value'])->toBe('Vigia de visitas atrasadas (novo)')
        ->and(Agent::query()->count())->toBe($agentsBefore);

    $this->postJson(route('ai.chat.confirm', $conversation->id))->assertOk();

    $agent = Agent::query()->where('name', 'Vigia de visitas atrasadas')->firstOrFail();
    $flow = AgentAutomation::query()->where('agent_id', $agent->id)->firstOrFail();

    expect($agent->enabled)->toBeFalse()
        ->and($agent->created_by)->toBe(auth()->id())
        ->and($agent->permission_role_id)->not->toBeNull()
        ->and($flow->enabled)->toBeFalse()
        ->and($flow->trigger_config['schedule']['daily_times'] ?? [])->toContain('07:30')
        ->and($conversation->messages()->pluck('content')->implode("\n"))->toContain('desligados');

    $created = $conversation->messages()->where('role', 'assistant')->get()
        ->flatMap(fn ($message) => $message->metadata['blocks'] ?? [])
        ->firstWhere('type', 'agent_created');

    expect($created)->toMatchArray(['flow_id' => $flow->id, 'enabled' => false, 'kind' => 'recurring', 'can_toggle' => true]);

    $this->postJson(route('ai.automation.flows.activation', $flow), ['enabled' => true])
        ->assertOk()->assertJson(['enabled' => true, 'agent_enabled' => true]);

    expect($flow->fresh()->enabled)->toBeTrue()
        ->and($agent->fresh()->enabled)->toBeTrue();

    $this->actingAs(userWithPermissions('sem-ligar', ['ai.use', 'automation.agents.view', 'automation.flows.create']));
    $this->postJson(route('ai.automation.flows.activation', $flow), ['enabled' => false])->assertForbidden();

    expect($flow->fresh()->enabled)->toBeTrue();
});

test('delegação pontual roda uma vez como quem delegou e fica na auditoria da Central', function () {
    WorkflowAutomationAgent::fake(['Revisei as visitas atrasadas.']);
    $proposal = newAgentProposal(['flow' => ['kind' => 'once', 'name' => 'Revisar visitas agora'], 'agent' => ['name' => 'Revisor pontual']]);

    CapabilityAugmentedAgent::fake([
        new ToolCall('call_1', 'ApplyAgentProposalTool', ['proposal' => json_encode($proposal)]),
    ]);

    $response = $this->postJson(route('ai.chat.capabilities.run', 'delegate_to_agent'), [
        'context' => ['route' => 'field.visits.index'],
        'input' => ['question' => 'Revisar as visitas atrasadas agora'],
    ])->assertOk();

    $this->postJson(route('ai.chat.confirm', $response->json('conversation.id')))->assertOk();

    $agent = Agent::query()->where('name', 'Revisor pontual')->firstOrFail();
    $run = AgentRun::query()->where('agent_id', $agent->id)->latest('created_at')->first();
    $actingUser = (fn (Agent $agent) => $this->resolveActingUser($agent))->call(app(AutomationAgentExecutor::class), $agent);

    expect($run)->not->toBeNull()
        ->and($run->trigger_kind)->toBe('manual')
        ->and($actingUser?->id)->toBe(auth()->id())
        ->and(AgentAutomation::query()->where('agent_id', $agent->id)->value('enabled'))->toBeFalse();
});

test('aplicar proposta exige permissão de criar na Central', function () {
    $this->actingAs(userWithPermissions('so-ve-central', ['ai.use', 'automation.agents.view', 'automation.flows.create']));

    $result = json_decode((string) app(ApplyAgentProposalTool::class)->handle(
        new Request(['proposal' => json_encode(newAgentProposal())]),
    ), true);

    expect($result['error'] ?? $result)->toBeString()
        ->and(Agent::query()->where('name', 'Vigia de visitas atrasadas')->exists())->toBeFalse();
});

test('agente criado a partir de um achado roda a verificação de origem; referência desconhecida é descartada', function () {
    $known = AgentProposal::normalize(newAgentProposal());
    $unknown = AgentProposal::normalize(newAgentProposal(['source' => ['probe_ref' => 'inventado.regra']]));

    expect($known['source']['probe_ref'])->toBe('field.overdue_visits')
        ->and($known['agent']['instructions'])->toContain('RunMonitoringChecksTool com check_refs=["field.overdue_visits"]')
        ->and($unknown['source'])->not->toHaveKey('probe_ref')
        ->and($unknown['agent']['instructions'])->not->toContain('RunMonitoringChecksTool');
});

test('agentes da Central rodam as verificações determinísticas com as permissões de quem executa', function () {
    $agent = Agent::query()->firstOrFail();
    $tools = collect(app(AutomationToolRegistry::class)->toolsFor(auth()->user(), $agent, AgentAutonomy::Observe));

    expect($tools->contains(fn ($tool) => $tool instanceof RunMonitoringChecksTool))->toBeTrue();

    $rental = CommercialDocument::query()->create(['type' => 'rental', 'status' => 'active', 'number' => 'LOC-MON-1', 'total' => 100, 'start_date' => now()->subMonths(13)->toDateString(), 'adjustment_index' => 'fixed', 'adjustment_percent' => 10]);
    CommercialDocument::query()->create(['type' => 'rental', 'status' => 'active', 'number' => 'LOC-MON-2', 'total' => 200, 'start_date' => now()->subMonths(13)->toDateString(), 'adjustment_index' => 'fixed', 'adjustment_percent' => 10]);

    $tool = new RunMonitoringChecksTool(app(ProbeRegistry::class), app(AuditCheckRegistry::class));
    $catalog = json_decode((string) $tool->handle(new Request([])), true);
    $company = json_decode((string) $tool->handle(new Request(['check_refs' => ['commercial.rental_adjustment_due', 'audit.closed_rental_equipment_out', 'nao.existe']])), true);
    $onEvent = json_decode((string) (new RunMonitoringChecksTool(app(ProbeRegistry::class), app(AuditCheckRegistry::class), $rental))
        ->handle(new Request(['check_refs' => ['commercial.rental_adjustment_due']])), true);

    expect(collect($catalog['available'])->pluck('check_ref'))->toContain('commercial.uncharged_contract_penalties', 'field.overdue_visits')
        ->and($company['results'][0])->toMatchArray(['probe_ref' => 'commercial.rental_adjustment_due', 'count' => 2])
        ->and($company['results'][0]['facts']['recurring_increase_per_period'])->toEqual(30.0)
        ->and($company['results'][0])->not->toHaveKey('amount')
        ->and($company['results'][2]['status'])->toBe('unknown')
        ->and($onEvent['results'][0]['count'])->toBe(1);

    $this->actingAs(userWithPermissions('so-campo', ['field.visits.view']));
    $denied = json_decode((string) $tool->handle(new Request(['check_refs' => ['commercial.rental_adjustment_due']])), true);

    expect($denied['results'][0]['status'])->toBe('skipped_without_permission')
        ->and(collect(json_decode((string) $tool->handle(new Request([])), true)['available'])->pluck('check_ref'))->not->toContain('commercial.rental_adjustment_due');
});

test('na fila, o agente enxerga só as filiais de quem executa e o recorte é desfeito ao terminar', function () {
    $rental = CommercialDocument::query()->create(['type' => 'rental', 'status' => 'active', 'number' => 'LOC-FIL-'.Str::random(4), 'branch_id' => (string) Branch::query()->value('id'), 'total' => 100]);
    $restricted = userWithPermissions('so-uma-filial', ['commercial.rentals.view']);
    TenantMember::query()->whereKey($restricted->id)->update(['location_access' => 'restricted']);
    $master = User::query()->where('is_master', true)->firstOrFail();

    $visibleTo = fn (User $user) => LocationAccess::runScopedAs($user, fn () => CommercialDocument::query()->whereKey($rental->id)->exists());

    expect(app()->runningInConsole())->toBeTrue()
        ->and($visibleTo($restricted))->toBeFalse()
        ->and($visibleTo($master))->toBeTrue()
        ->and(LocationAccess::shouldApplyScopes())->toBeFalse()
        ->and(app()->bound(LocationAccess::class))->toBeFalse()
        ->and(CommercialDocument::query()->whereKey($rental->id)->exists())->toBeTrue();
});
