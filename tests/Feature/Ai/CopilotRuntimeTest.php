<?php

use App\Ai\Agents\CockpitCopilotAgent;
use App\Ai\Agents\CostCenterCopilotAgent;
use App\Ai\Agents\ScreenCopilotAgent;
use App\Ai\Runtime\AgentKernel;
use App\Ai\Runtime\ConversationHistory;
use App\Ai\Runtime\UnfulfilledAnnouncementGuard;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\CostCenters\CreateCostCenterTool;
use App\Models\Agent as AutomationAgent;
use App\Models\AiConversation;
use App\Models\AiUsageEvent;
use App\Models\CostCenter;
use App\Models\ProductUnit;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\AiChatService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function copilotConversation(array $context = []): AiConversation
{
    return AiConversation::query()->create([
        'user_id' => auth()->id(),
        'title' => 'Teste',
        'status' => 'active',
        'context' => $context,
    ]);
}

test('histórico do agente traz as mensagens mais recentes sem repetir a mensagem atual', function () {
    $conversation = copilotConversation();
    $chat = app(AiChatService::class);

    foreach (range(1, 6) as $turn) {
        $chat->addMessage($conversation, 'user', "pergunta {$turn}");
        $this->travel(1)->seconds();
        $chat->addMessage($conversation, 'assistant', "resposta {$turn}");
        $this->travel(1)->seconds();
    }

    $chat->addMessage($conversation, 'user', 'pergunta atual');

    $history = ConversationHistory::recent($conversation, 4);
    $contents = array_map(fn ($message) => $message->content, $history);

    expect($contents)->toBe(['pergunta 5', 'resposta 5', 'pergunta 6', 'resposta 6']);

    $withCurrent = ConversationHistory::recent($conversation, 2, excludeCurrentUserMessage: false);

    expect(end($withCurrent))->toBeInstanceOf(UserMessage::class)
        ->and(end($withCurrent)->content)->toBe('pergunta atual');
});

test('ferramenta que grava pede confirmação, mas devolve o erro direto sem permissão', function () {
    $tool = new CreateCostCenterTool;
    $request = new Request(['code' => 'ADM', 'name' => 'Administrativo']);

    expect($tool->shouldRequestApproval($request))->toBeInstanceOf(Approval::class);

    $withoutPermission = User::factory()->create();
    Tenant::query()->find('demo')?->users()->syncWithoutDetaching([$withoutPermission->id]);
    test()->actingAs($withoutPermission);

    expect((new CreateCostCenterTool)->shouldRequestApproval($request))->toBeNull();
});

test('confirmação executa a ferramenta pelo próprio agente da tela, sem tabela fixa', function () {
    $conversation = copilotConversation(['route' => 'settings.cost-centers.index']);
    $conversation->update(['pending_approvals' => [[
        'id' => 'call-1',
        'tool' => 'CreateEntityRecordTool',
        'arguments' => ['payload' => ['code' => 'IAX', 'name' => 'Centro criado pela IA']],
    ]]]);

    $result = app(AiChatService::class)->confirmPendingApprovals(
        $conversation->fresh(),
        auth()->user(),
        AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']),
    );

    expect(CostCenter::query()->where('code', 'IAX')->exists())->toBeTrue()
        ->and($result['conversation']->pending_approvals)->toBeNull();
});

test('confirmação de ação do AutomationStudio delegada pela GIA funciona', function () {
    $conversation = copilotConversation(['route' => 'cockpit.index', 'delegated_agent' => 'automation-studio']);
    $conversation->update(['pending_approvals' => [[
        'id' => 'call-2',
        'tool' => 'CreateAutomationAgentTool',
        'agent_key' => 'automation-studio',
        'arguments' => [
            'name' => 'Cobrança automática',
            'instructions' => 'Verifica títulos vencidos e avisa o responsável financeiro todos os dias pela manhã.',
            'autonomy' => 'observe',
        ],
    ]]]);

    app(AiChatService::class)->confirmPendingApprovals(
        $conversation->fresh(),
        auth()->user(),
        AiAssistantContext::fromArray($conversation->context),
    );

    expect(AutomationAgent::query()->where('name', 'Cobrança automática')->exists())->toBeTrue();
});

test('agentes têm teto de passos por papel', function () {
    config(['ai_assistant.max_steps.screen' => 7, 'ai_assistant.max_steps.orchestrator' => 13]);

    $screen = (new ReflectionClass(CostCenterCopilotAgent::class))->newInstanceWithoutConstructor();
    $orchestrator = (new ReflectionClass(CockpitCopilotAgent::class))->newInstanceWithoutConstructor();

    expect($screen->maxSteps())->toBe(7)
        ->and($orchestrator->maxSteps())->toBe(13);
});

test('turno do copiloto de tela registra consumo e usa o modelo do papel', function () {
    config(['ai_assistant.models.screen' => 'modelo-barato-teste']);
    ScreenCopilotAgent::fake(['Tenho 3 centros de custo ativos.']);

    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);
    $chat = app(AiChatService::class);
    $conversation = $chat->findOrCreateConversation(auth()->user(), $context);

    $chat->processMessage($conversation, auth()->user(), 'Quantos centros de custo existem?', $context);

    $event = AiUsageEvent::query()->where('conversation_id', $conversation->id)->first();

    expect($event)->not->toBeNull()
        ->and($event->role)->toBe('screen')
        ->and($event->agent)->toBe('ScreenCopilotAgent')
        ->and($event->model)->toBe('modelo-barato-teste')
        ->and($event->status)->toBe('ok');
});

test('limite mensal de tokens bloqueia o turno sem chamar o modelo', function () {
    config(['ai_assistant.limits.max_tokens_per_month' => 100]);
    app(AgentKernel::class)->record('Teste', 'screen', 'openai', 'x', new Usage(90, 20), 1, 'ok', 10);
    ScreenCopilotAgent::fake(['não deveria responder']);

    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);
    $chat = app(AiChatService::class);
    $conversation = $chat->findOrCreateConversation(auth()->user(), $context);

    $result = $chat->processMessage($conversation, auth()->user(), 'Oi', $context);

    expect($result['conversation']->messages->last()->content)->toContain('limite mensal');
    ScreenCopilotAgent::assertNeverPrompted();
});

test('resultado da ação confirmada fica no histórico do agente para o próximo turno', function () {
    $conversation = copilotConversation(['route' => 'settings.cost-centers.index']);
    $conversation->update(['pending_approvals' => [[
        'id' => 'call-3',
        'tool' => 'CreateEntityRecordTool',
        'arguments' => ['payload' => ['code' => 'MEM', 'name' => 'Centro memória']],
    ]]]);

    app(AiChatService::class)->confirmPendingApprovals(
        $conversation->fresh(),
        auth()->user(),
        AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']),
    );

    $history = ConversationHistory::recent($conversation->fresh(), 5, excludeCurrentUserMessage: false);
    $joined = implode("\n", array_map(fn ($message) => $message->content, $history));

    expect($joined)->toContain('Resultado das ações confirmadas')
        ->and($joined)->toContain(CostCenter::query()->where('code', 'MEM')->value('id'));
});

test('confirmar duas vezes (clique duplo, duas abas) grava uma vez só', function () {
    $conversation = copilotConversation(['route' => 'settings.cost-centers.index']);
    $conversation->update(['pending_approvals' => [[
        'id' => 'call-1',
        'tool' => 'CreateEntityRecordTool',
        'agent_key' => 'cost-centers',
        'arguments' => ['payload' => ['code' => 'DUPL', 'name' => 'Clique duplo']],
    ]]]);
    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);
    $service = app(AiChatService::class);

    $service->confirmPendingApprovals(AiConversation::query()->find($conversation->id), auth()->user(), $context);
    $second = $service->confirmPendingApprovals(AiConversation::query()->find($conversation->id), auth()->user(), $context);

    expect(CostCenter::query()->where('code', 'DUPL')->count())->toBe(1)
        ->and($second['conversation']->messages->last()->content)->toBe('Não há ação pendente para confirmar.');
});

test('aprovação só executa no agente que a propôs, nunca em outra tela com a mesma tool', function () {
    $conversation = copilotConversation(['route' => 'settings.product-units.index']);
    $conversation->update(['pending_approvals' => [[
        'id' => 'call-1',
        'tool' => 'CreateEntityRecordTool',
        'agent_key' => 'agente-que-nao-existe',
        'arguments' => ['payload' => ['code' => 'ERRADO', 'name' => 'Não deve gravar']],
    ]]]);

    $result = app(AiChatService::class)->confirmPendingApprovals(
        $conversation->fresh(),
        auth()->user(),
        AiAssistantContext::fromArray(['route' => 'settings.product-units.index']),
    );

    expect(ProductUnit::query()->where('code', 'ERRADO')->exists())->toBeFalse()
        ->and($result['conversation']->messages->last()->content)->toContain('não pode mais ser executada');
});

test('falha numa ação avisa que as seguintes não foram executadas', function () {
    CostCenter::query()->create(['code' => 'JAEXISTE', 'name' => 'Já existe']);
    $conversation = copilotConversation(['route' => 'settings.cost-centers.index']);
    $conversation->update(['pending_approvals' => [
        ['id' => 'call-1', 'tool' => 'CreateEntityRecordTool', 'agent_key' => 'cost-centers', 'arguments' => ['payload' => ['code' => 'JAEXISTE', 'name' => 'Repetido']]],
        ['id' => 'call-2', 'tool' => 'CreateEntityRecordTool', 'agent_key' => 'cost-centers', 'arguments' => ['payload' => ['code' => 'SEGUNDO', 'name' => 'Segundo']]],
    ]]);

    $result = app(AiChatService::class)->confirmPendingApprovals(
        $conversation->fresh(),
        auth()->user(),
        AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']),
    );

    expect(CostCenter::query()->where('code', 'SEGUNDO')->exists())->toBeFalse()
        ->and($result['conversation']->messages->last()->content)->toContain('não foi executada');
});

test('erro do provedor no copiloto de tela responde ao usuário em vez de deixar a pergunta sem resposta', function () {
    ScreenCopilotAgent::fake(fn () => throw new RuntimeException('provedor fora do ar'));

    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);
    $chat = app(AiChatService::class);
    $conversation = $chat->findOrCreateConversation(auth()->user(), $context);

    $result = $chat->processMessage($conversation, auth()->user(), 'Quantos centros existem?', $context);
    $messages = $result['conversation']->messages;

    expect($messages->last()->role)->toBe('assistant')
        ->and($messages->last()->content)->toContain('Não consegui responder agora')
        ->and(AiUsageEvent::query()->where('conversation_id', $conversation->id)->value('status'))->toBe('error');
});

test('copiloto que só anuncia a consulta continua sozinho e responde com o resultado no mesmo turno', function () {
    ScreenCopilotAgent::fake([
        'Vou consultar os centros de custo para responder. Um momento, por favor.',
        'Existem 3 centros de custo ativos.',
        'não deveria haver terceira chamada',
    ]);

    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);
    $chat = app(AiChatService::class);
    $conversation = $chat->findOrCreateConversation(auth()->user(), $context);

    $result = $chat->processMessage($conversation, auth()->user(), 'Quantos centros de custo existem?', $context);
    $assistantMessages = $result['conversation']->messages->where('role', 'assistant');

    ScreenCopilotAgent::assertPromptedTimes(2);
    ScreenCopilotAgent::assertPrompted(fn ($prompt) => $prompt->prompt === UnfulfilledAnnouncementGuard::CONTINUATION_PROMPT);

    expect($assistantMessages)->toHaveCount(1)
        ->and($assistantMessages->first()->content)->toBe('Existem 3 centros de custo ativos.');
});
