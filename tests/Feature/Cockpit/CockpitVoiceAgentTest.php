<?php

use App\Ai\Agents\CockpitCopilotAgent;
use App\Ai\Support\CockpitContextResolver;
use App\Ai\Tools\Cockpit\GetBillingSummaryTool;
use App\Ai\Tools\Cockpit\GetCockpitDrilldownTool;
use App\Ai\Tools\Cockpit\GetCurrentContextTool;
use App\Ai\Tools\Cockpit\GetFirstSaleTool;
use App\Ai\Tools\Cockpit\GetSalesSummaryTool;
use App\Ai\Tools\Cockpit\GetTicketStatsTool;
use App\Ai\Tools\Cockpit\GetTopSellingProductsTool;
use App\Ai\Tools\Cockpit\ListCockpitDrilldownScopesTool;
use App\Ai\Tools\Cockpit\ListCockpitToolsTool;
use App\Ai\Tools\Cockpit\ListScreenAgentsTool;
use App\Ai\Tools\Cockpit\QuerySaleProductsTool;
use App\Ai\Tools\Cockpit\ResolveRelativeDateTool;
use App\Models\AiConversation;
use App\Models\Partner;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\CockpitVoiceChatService;
use App\Services\Ai\ElevenLabsTimedSpeech;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('login marca welcome e cockpit consome flag uma vez', function () {
    $user = auth()->user();

    $this->post(route('logout'));

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard'));

    $first = $this->get(route('cockpit.index'));
    $first->assertOk();
    $first->assertInertia(fn ($page) => $page->where('cockpitVoiceWelcome', true));

    $second = $this->get(route('cockpit.index'));
    $second->assertInertia(fn ($page) => $page->where('cockpitVoiceWelcome', false));
});

test('GetCurrentContextTool retorna first_name e timezone', function () {
    $user = auth()->user();
    $tool = app(GetCurrentContextTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['user']['full_name'])->toBe($user->name)
        ->and($payload['user']['first_name'])->not->toBeEmpty()
        ->and($payload['agent']['name'])->toBe('Gia')
        ->and($payload)->toHaveKeys(['now', 'timezone', 'greeting']);
});

test('welcome message usa formato curto com primeiro nome', function () {
    $user = auth()->user();
    $message = app(CockpitContextResolver::class)->buildWelcomeMessage($user);

    expect($message)->toMatch('/^(Bom dia|Boa tarde|Boa noite) /')
        ->and($message)->toContain(app(CockpitContextResolver::class)->firstName($user))
        ->and($message)->toContain('o que você precisa hoje?');
});

test('ResolveRelativeDateTool resolve hoje no timezone', function () {
    $tool = app(ResolveRelativeDateTool::class);
    $payload = json_decode((string) $tool->handle(new Request(['phrase' => 'hoje'])), true);

    expect($payload['from'])->toBe(now()->toDateString())
        ->and($payload['to'])->toBe(now()->toDateString());
});

test('ResolveRelativeDateTool resolve este ano', function () {
    $tool = app(ResolveRelativeDateTool::class);
    $payload = json_decode((string) $tool->handle(new Request(['phrase' => 'este ano'])), true);

    expect($payload['from'])->toBe(now()->startOfYear()->toDateString())
        ->and($payload['to'])->toBe(now()->endOfYear()->toDateString());
});

test('ResolveRelativeDateTool resolve últimos 60 dias', function () {
    $tool = app(ResolveRelativeDateTool::class);
    $payload = json_decode((string) $tool->handle(new Request(['phrase' => 'últimos 60 dias'])), true);

    expect($payload['from'])->toBe(now()->subDays(59)->toDateString())
        ->and($payload['to'])->toBe(now()->toDateString())
        ->and($payload['label'])->toBe('Últimos 60 dias');
});

test('ResolveRelativeDateTool resolve ano, mês explícito e últimos N meses', function (string $phrase, string $from, string $to) {
    $this->travelTo('2026-12-04 10:00:00');

    $payload = json_decode((string) app(ResolveRelativeDateTool::class)->handle(new Request(['phrase' => $phrase])), true);

    expect($payload['from'])->toBe($from)
        ->and($payload['to'])->toBe($to);
})->with([
    ['2026', '2026-01-01', '2026-12-31'],
    ['em 2025', '2025-01-01', '2025-12-31'],
    ['março de 2025', '2025-03-01', '2025-03-31'],
    ['novembro', '2026-11-01', '2026-11-30'],
    ['últimos 3 meses', '2026-10-01', '2026-12-04'],
]);

test('ResolveRelativeDateTool resolve todo o histórico de vendas', function () {
    $tool = app(ResolveRelativeDateTool::class);
    $payload = json_decode((string) $tool->handle(new Request(['phrase' => 'desde a primeira venda que existe'])), true);

    expect($payload)->toHaveKeys(['from', 'to', 'label', 'all_time'])
        ->and($payload['all_time'])->toBeTrue()
        ->and($payload['to'])->toBe(now()->toDateString());
});

test('ListCockpitToolsTool retorna catálogo de ferramentas', function () {
    $tool = app(ListCockpitToolsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['tools'])->toBeArray()
        ->and(collect($payload['tools'])->pluck('name'))->toContain(
            'GetSalesSummaryTool',
            'GetTopSellingProductsTool',
            'DelegateToScreenAgentTool',
            'ListScreenAgentsTool',
        )
        ->and(collect($payload['tools'])->pluck('name'))->not->toContain('CreatePartnerTool');
});

test('ListScreenAgentsTool lista agente de parceiros', function () {
    $tool = app(ListScreenAgentsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['agents'])->toBeArray()
        ->and(collect($payload['agents'])->pluck('key'))->toContain('partners', 'product-labels');
});

test('ListCockpitDrilldownScopesTool retorna escopos válidos', function () {
    $tool = app(ListCockpitDrilldownScopesTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['scopes'])->toBeArray()
        ->and(collect($payload['scopes'])->pluck('scope'))->toContain('sales_top_products', 'tickets_sla_risk');
});

test('GetSalesSummaryTool aceita all_time', function () {
    $tool = app(GetSalesSummaryTool::class);
    $payload = json_decode((string) $tool->handle(new Request(['all_time' => true])), true);

    expect($payload)->toHaveKeys(['period', 'sales_count', 'sales_total', 'all_time', 'first_sale'])
        ->and($payload['all_time'])->toBeTrue();
});

test('GetFirstSaleTool retorna estrutura da primeira venda', function () {
    $tool = app(GetFirstSaleTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKey('sale');

    if ($payload['sale'] !== null) {
        expect($payload['sale'])->toHaveKeys(['id', 'date', 'total', 'partner_name']);
    }
});

test('GetSalesSummaryTool aceita filtro de periodo', function () {
    $tool = app(GetSalesSummaryTool::class);
    $from = now()->subDays(59)->toDateString();
    $to = now()->toDateString();
    $payload = json_decode((string) $tool->handle(new Request([
        'from' => $from,
        'to' => $to,
    ])), true);

    expect($payload)->toHaveKeys(['period', 'sales_count', 'sales_total'])
        ->and($payload['period']['from'])->toBe($from)
        ->and($payload['period']['to'])->toBe($to)
        ->and($payload['sales_count'])->toBeInt()
        ->and($payload['sales_total'])->toBeNumeric();
});

test('GetBillingSummaryTool aceita filtro de periodo', function () {
    $tool = app(GetBillingSummaryTool::class);
    $payload = json_decode((string) $tool->handle(new Request([
        'from' => '2026-08-01',
        'to' => '2026-08-31',
    ])), true);

    expect($payload)->toHaveKeys(['period', 'invoiced', 'total'])
        ->and($payload['period']['from'])->toBe('2026-08-01');
});

test('GetCockpitDrilldownTool tickets_sla_risk inclui summary de atraso', function () {
    $tool = app(GetCockpitDrilldownTool::class);
    $payload = json_decode((string) $tool->handle(new Request(['scope' => 'tickets_sla_risk'])), true);

    expect($payload)->toHaveKeys(['summary', 'rows'])
        ->and($payload['summary'])->toHaveKeys(['count', 'avg_overdue_minutes', 'avg_minutes_until_breach']);
});

test('QuerySaleProductsTool lista produtos vendidos', function () {
    $tool = app(QuerySaleProductsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKey('items')
        ->and($payload['items'])->toBeArray();
});

test('GetTopSellingProductsTool retorna produto lider', function () {
    $tool = app(GetTopSellingProductsTool::class);
    $payload = json_decode((string) $tool->handle(new Request(['days' => 30, 'limit' => 5])), true);

    expect($payload)->toHaveKeys(['period_days', 'top_product', 'items'])
        ->and($payload['items'])->toBeArray();
});

test('GetCockpitDrilldownTool aceita sales_top_products', function () {
    $tool = app(GetCockpitDrilldownTool::class);
    $payload = json_decode((string) $tool->handle(new Request(['scope' => 'sales_top_products'])), true);

    expect($payload['scope'])->toBe('sales_top_products')
        ->and($payload)->toHaveKeys(['rows', 'summary']);
});

test('cockpit voice session arquiva anterior e welcome persiste mensagem', function () {
    $user = auth()->user();
    $service = app(CockpitVoiceChatService::class);

    $first = $service->startSession($user);
    $second = $service->startSession($user);

    expect($first->fresh()->status)->toBe('archived')
        ->and($second->status)->toBe('active');

    $result = $service->processWelcome($second, $user);

    expect($result['text'])->toContain(app(CockpitContextResolver::class)->firstName($user))
        ->and($second->fresh()->messages)->toHaveCount(1);
});

test('cockpit voice turn user retorna processing', function () {
    CockpitCopilotAgent::fake(['Hoje você tem zero títulos vencidos.']);

    $user = auth()->user();
    $service = app(CockpitVoiceChatService::class);
    $conversation = $service->startSession($user);

    $response = $this->postJson(route('ai.cockpit.turn'), [
        'conversation_id' => $conversation->id,
        'kind' => 'user',
        'message' => 'Quanto tenho a receber hoje?',
    ]);

    $response->assertOk();
    expect($response->json('status'))->toBe('processing');
});

test('cockpit voice user turn persiste resposta visivel do agente', function () {
    CockpitCopilotAgent::fake(['Olá! Em que posso ajudar?']);

    $user = auth()->user();
    $service = app(CockpitVoiceChatService::class);
    $conversation = $service->startSession($user);

    $service->addMessage($conversation, 'user', 'olá');
    $service->runAgentStream($conversation->fresh(), $user, 'olá');

    $payload = $service->serializeConversation($conversation->fresh('messages'));
    $assistant = collect($payload['messages'])->where('role', 'assistant')->last();

    expect($assistant)->not->toBeNull()
        ->and($assistant['content'])->not->toBeEmpty()
        ->and($assistant['content'])->toContain('Olá');
});

test('cockpit voice user turn sem texto do modelo devolve fallback', function () {
    CockpitCopilotAgent::fake(['']);

    $user = auth()->user();
    $service = app(CockpitVoiceChatService::class);
    $conversation = $service->startSession($user);

    $service->addMessage($conversation, 'user', 'olá');
    $service->runAgentStream($conversation->fresh(), $user, 'olá');

    $payload = $service->serializeConversation($conversation->fresh('messages'));
    $assistant = collect($payload['messages'])->where('role', 'assistant')->last();

    expect($assistant['content'] ?? '')->toBe('Desculpe, não consegui formular uma resposta.');
});

test('GetTicketStatsTool respeita permissão tickets.view', function () {
    $user = User::factory()->create();
    $tenant = Tenant::query()->find('demo');
    $tenant?->users()->syncWithoutDetaching([$user->id]);
    tenancy()->initialize($tenant);
    test()->actingAs($user);

    $tool = app(GetTicketStatsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKey('error');
});

test('ElevenLabsTimedSpeech agrupa palavras com timestamps', function () {
    Http::fake([
        'api.elevenlabs.io/*' => Http::response([
            'audio_base64' => base64_encode('fake-audio'),
            'alignment' => [
                'characters' => ['O', 'l', 'á', ' ', 'm', 'u', 'n', 'd', 'o'],
                'character_start_times_seconds' => [0, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8],
                'character_end_times_seconds' => [0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.9],
            ],
        ]),
    ]);

    config([
        'ai.providers.eleven.key' => 'test-key',
        'ai.providers.eleven.headers' => ['X-Proxy-Token' => 'proxy-test-token'],
    ]);

    $result = app(ElevenLabsTimedSpeech::class)->synthesize('Olá mundo');

    Http::assertSent(fn (Illuminate\Http\Client\Request $request): bool => $request->hasHeader('X-Proxy-Token', 'proxy-test-token'));

    expect($result['words'])->toHaveCount(2)
        ->and($result['words'][0]['text'])->toBe('Olá')
        ->and($result['words'][1]['text'])->toBe('mundo');
});

test('cockpit voice welcome registra pergunta e resposta no log', function () {
    config(['ai_assistant.cockpit.log_turns' => true]);

    Log::shouldReceive('info')
        ->once()
        ->with('cockpit.voice.agent.turn', Mockery::on(function (array $context) {
            $user = auth()->user();

            return ($context['kind'] ?? null) === 'welcome'
                && str_contains((string) ($context['answer'] ?? ''), app(CockpitContextResolver::class)->firstName($user));
        }));

    $user = auth()->user();
    $service = app(CockpitVoiceChatService::class);
    $conversation = $service->startSession($user);

    $service->processWelcome($conversation, $user);
});

test('canal ai autoriza dono da conversa cockpit', function () {
    $conversation = AiConversation::query()->create([
        'user_id' => auth()->id(),
        'title' => 'Cockpit',
        'context_key' => CockpitContextResolver::CONTEXT_KEY,
    ]);

    $response = $this->postJson('/broadcasting/auth', [
        'socket_id' => '1.1',
        'channel_name' => 'private-tenant.'.tenant('id').'.ai.'.$conversation->uuid,
    ]);

    $response->assertOk();
});

test('cockpit voice confirm pending approval executa create partner', function () {
    $user = auth()->user();
    $service = app(CockpitVoiceChatService::class);
    $conversation = $service->startSession($user);
    $document = '11222333000181';

    $conversation->update([
        'pending_approvals' => [[
            'id' => 'tool-call-voice-1',
            'tool' => 'CreatePartnerTool',
            'arguments' => [
                'payload' => [
                    'type' => 'pj',
                    'name' => 'Cliente Voz Gia',
                    'legal_name' => 'Cliente Voz Gia LTDA',
                    'document' => $document,
                    'is_client' => true,
                    'status' => 'active',
                ],
                'field_sources' => ['legal_name' => 'receitaws'],
            ],
        ]],
    ]);

    $result = $service->confirmPendingApprovals($conversation->fresh(), $user);

    expect($result['conversation']['pending_approvals'])->toBeNull()
        ->and(Partner::query()->where('legal_name', 'Cliente Voz Gia LTDA')->exists())->toBeTrue();
});

test('cockpit voice reject pending approval limpa pendências', function () {
    $user = auth()->user();
    $service = app(CockpitVoiceChatService::class);
    $conversation = $service->startSession($user);

    $conversation->update([
        'pending_approvals' => [[
            'id' => 'tool-call-voice-2',
            'tool' => 'CreatePartnerTool',
            'arguments' => [
                'payload' => [
                    'type' => 'pj',
                    'name' => 'Cancelado',
                    'document' => '55443322110011',
                    'is_client' => true,
                ],
            ],
        ]],
    ]);

    $result = $service->rejectPendingApprovals($conversation->fresh());

    expect($result['conversation']['pending_approvals'])->toBeNull();
});

test('cockpit voice turn bloqueia quando há pending approval', function () {
    $user = auth()->user();
    $service = app(CockpitVoiceChatService::class);
    $conversation = $service->startSession($user);

    $conversation->update([
        'pending_approvals' => [[
            'id' => 'tool-call-voice-3',
            'tool' => 'UpdatePartnerTool',
            'arguments' => ['partner_id' => 'fake', 'payload' => ['name' => 'X']],
        ]],
    ]);

    expect(fn () => $service->processUserTurn($conversation->fresh(), $user, 'continuar'))
        ->toThrow(InvalidArgumentException::class);
});
