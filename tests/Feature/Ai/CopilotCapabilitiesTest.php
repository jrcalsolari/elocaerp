<?php

use App\Ai\Agents\PartnerCopilotAgent;
use App\Ai\Capabilities\Capabilities\BlindSpotAnalysisCapability;
use App\Ai\Capabilities\CapabilityAugmentedAgent;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\CopilotCapabilityRegistry;
use App\Ai\Capabilities\Probes\Financial\OverdueTitlesProbe;
use App\Ai\Capabilities\Results\CopilotResultBlockValidator;
use App\Ai\Capabilities\Results\ResultBlockContext;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\CommercialDocuments\QueryCommercialDocumentsTool;
use App\Models\AiConversation;
use App\Models\FinancialTitle;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantMemberSyncService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    config(['ai_capabilities.probe_cache_seconds' => 0]);
});

function userWithoutTenantPermissions(): User
{
    $user = User::factory()->create();
    $tenant = Tenant::query()->find('demo');
    $tenant->users()->syncWithoutDetaching([$user->id]);
    app(TenantMemberSyncService::class)->upsertForTenant($tenant->getKey(), $user);

    $role = Role::query()->firstOrCreate(['name' => 'sem-permissoes-copiloto', 'guard_name' => 'web'], ['id' => (string) Str::uuid()]);
    $role->syncPermissions([]);
    $user->syncRoles([$role->name]);

    return $user;
}

test('painel destaca as ferramentas da tela operacional e explica as indisponíveis', function () {
    $registry = app(CopilotCapabilityRegistry::class);

    $rentals = $registry->forPanel(auth()->user(), AiAssistantContext::fromArray(['route' => 'commercial.rentals.index']));
    $settings = $registry->forPanel(auth()->user(), AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']));

    expect(array_column($rentals['featured'], 'key'))->toContain('blind_spot_analysis', 'money_finder', 'investigate')
        ->and($settings['featured'])->toBe([])
        ->and(collect($settings['all'])->where('section', 'analysis')->every(fn (array $item) => ! $item['available'] && $item['unavailable_reason'] !== null))->toBeTrue()
        ->and(collect($settings['all'])->firstWhere('key', 'delegate_to_agent')['available'])->toBeTrue();
});

test('ferramenta grava a intenção e devolve só blocos validados, sem alterar dados', function () {
    CapabilityAugmentedAgent::fake([
        new ToolCall('call_1', 'PresentCopilotResultTool', ['blocks' => json_encode([
            ['type' => 'analysis_coverage', 'note' => 'Nada relevante encontrado.'],
            ['type' => 'finding_card', 'title' => 'Inventado', 'category' => 'financial_risk', 'severity' => 'high',
                'explanation' => 'x', 'records' => [['entity_type' => 'financial_title', 'id' => '01a00000-0000-7000-8000-000000000000']]],
            ['type' => 'script', 'html' => '<script>alert(1)</script>'],
        ])]),
        'Verifiquei os pontos principais e não encontrei problemas.',
    ]);
    $titlesBefore = FinancialTitle::query()->count();

    $response = $this->postJson(route('ai.chat.capabilities.run', 'blind_spot_analysis'), [
        'context' => ['route' => 'financial.titles.receivable'],
    ])->assertOk();

    $messages = AiConversation::query()->findOrFail($response->json('conversation.id'))->messages()->orderBy('created_at')->get();
    $user = $messages->firstWhere('role', 'user');
    $assistant = $messages->firstWhere('role', 'assistant');
    $blocks = $assistant->metadata['blocks'] ?? [];

    expect($user->metadata['capability']['key'])->toBe('blind_spot_analysis')
        ->and($assistant->metadata['capability']['key'])->toBe('blind_spot_analysis')
        ->and(array_column($blocks, 'type'))->toContain('analysis_coverage')
        ->and(array_column($blocks, 'type'))->not->toContain('script')
        ->and(collect($blocks)->firstWhere('type', 'finding_card')['records'] ?? [])->toBe([])
        ->and(FinancialTitle::query()->count())->toBe($titlesBefore);
});

test('ferramenta somente leitura remove do especialista toda tool que grava', function () {
    $context = AiAssistantContext::fromArray(['route' => 'partners.index']);
    $capability = app(BlindSpotAnalysisCapability::class);
    $specialist = PartnerCopilotAgent::make(context: $context, conversationMessages: []);

    $agent = new CapabilityAugmentedAgent($specialist, $capability, 'instruções', []);
    $specialistTools = iterator_to_array((fn () => yield from $specialist->tools())(), false);

    expect(collect($specialistTools)->contains(fn ($tool) => CapabilityAugmentedAgent::writes($tool)))->toBeTrue()
        ->and(collect($agent->tools())->contains(fn ($tool) => CapabilityAugmentedAgent::writes($tool)))->toBeFalse();
});

test('execução recusa ferramenta desconhecida, indisponível, sem permissão ou em conversa de outro usuário', function () {
    CapabilityAugmentedAgent::fake(['não deveria responder']);

    $this->postJson(route('ai.chat.capabilities.run', 'nao_existe'), ['context' => ['route' => 'partners.index']])->assertNotFound();

    $this->postJson(route('ai.chat.capabilities.run', 'blind_spot_analysis'), ['context' => ['route' => 'settings.cost-centers.index']])
        ->assertForbidden();

    $other = AiConversation::query()->create(['user_id' => userWithoutTenantPermissions()->id, 'title' => 'x', 'status' => 'active', 'context' => []]);
    $this->postJson(route('ai.chat.capabilities.run', 'blind_spot_analysis'), [
        'conversation_id' => $other->id,
        'context' => ['route' => 'financial.titles.receivable'],
    ])->assertNotFound();

    $this->actingAs(userWithoutTenantPermissions());
    $this->postJson(route('ai.chat.capabilities.run', 'blind_spot_analysis'), ['context' => ['route' => 'financial.titles.receivable']])
        ->assertForbidden();

    CapabilityAugmentedAgent::assertNeverPrompted();
});

test('painel de dinheiro só aceita valores calculados pelas verificações, separados por classe', function () {
    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'description' => 'Mensalidade atrasada',
        'amount' => 1200,
        'due_date' => now()->subDays(20)->toDateString(),
    ]);

    $scope = CapabilityScope::fromContext(AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']));
    $result = app(OverdueTitlesProbe::class)->run($scope);

    expect($result->attention)->toBeTrue()
        ->and($result->amount)->toEqual(1200.0);

    $validated = app(CopilotResultBlockValidator::class)->validate([
        ['type' => 'money_panel', 'items' => [
            ['probe_ref' => 'financial.overdue_titles', 'title' => 'Cobrar vencidos', 'amount' => 999999],
            ['probe_ref' => 'inventado', 'title' => 'Dinheiro mágico', 'amount' => 5000],
        ]],
    ], new ResultBlockContext(auth()->user(), $scope, ['money_panel']));

    $panel = $validated['blocks'][0];

    expect($panel['items'])->toHaveCount(1)
        ->and($panel['items'][0]['amount'])->toEqual(1200.0)
        ->and(array_sum($panel['totals_by_class']))->toEqual(1200.0);
});

test('telas comerciais usam o copiloto comercial, cujas consultas exigem permissão do tipo', function () {
    $context = AiAssistantContext::fromArray(['route' => 'commercial.quotations.index']);

    expect($context->screenAgentKey())->toBe('commercial-documents')
        ->and($context->contextKey())->toBe('commercial_documents.quotation');

    $allowed = json_decode((string) (new QueryCommercialDocumentsTool($context))->handle(new Request([])), true);
    expect($allowed)->toHaveKeys(['type', 'total', 'by_status', 'rows'])
        ->and($allowed['type'])->toBe('quotation');

    $this->actingAs(userWithoutTenantPermissions());
    $denied = (string) (new QueryCommercialDocumentsTool($context))->handle(new Request([]));

    expect($denied)->not->toContain('by_status');
});

test('cobertura mostra o status real de cada verificação e gráficos por período ficam em ordem cronológica', function () {
    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'description' => 'Parcela vencida',
        'amount' => 300,
        'due_date' => now()->subDays(10)->toDateString(),
    ]);

    $scope = CapabilityScope::fromContext(AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']));
    $validated = app(CopilotResultBlockValidator::class)->validate([
        ['type' => 'analysis_coverage', 'checked' => ['Conferência manual extra']],
        ['type' => 'chart', 'categories' => ['2026-11', '2026-09', '2026-10'], 'series' => [['name' => 'Receita', 'data' => [3, 1, 2]]]],
    ], new ResultBlockContext(auth()->user(), $scope, ['analysis_coverage', 'chart']));

    [$coverage, $chart] = $validated['blocks'];
    $overdue = collect($coverage['checked'])->firstWhere('label', app(OverdueTitlesProbe::class)->label());

    expect($overdue['status'])->toBe('attention')
        ->and(collect($coverage['checked'])->firstWhere('label', 'Conferência manual extra')['status'])->toBe('ok')
        ->and($chart['categories'])->toBe(['2026-09', '2026-10', '2026-11'])
        ->and($chart['series'][0]['data'])->toEqual([1.0, 2.0, 3.0]);
});

test('investigação aceita causa descartada pelos dados', function () {
    $scope = CapabilityScope::fromContext(AiAssistantContext::fromArray(['route' => 'fiscal.documents.index']));
    $validated = app(CopilotResultBlockValidator::class)->validate([
        ['type' => 'hypothesis_list', 'items' => [['statement' => 'Documentos parados na SEFAZ', 'status' => 'discarded', 'evidence' => ['Nenhum documento parado há mais de 24h.']]]],
    ], new ResultBlockContext(auth()->user(), $scope, ['hypothesis_list']));

    expect($validated['blocks'][0]['items'][0]['status'])->toBe('discarded');
});

test('resposta sem blocos estruturados ganha a cobertura real montada pelo servidor', function () {
    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'description' => 'Parcela vencida',
        'amount' => 300,
        'due_date' => now()->subDays(10)->toDateString(),
    ]);
    CapabilityAugmentedAgent::fake(['Está tudo em ordem.']);

    $response = $this->postJson(route('ai.chat.capabilities.run', 'blind_spot_analysis'), [
        'context' => ['route' => 'financial.titles.receivable'],
    ])->assertOk();

    $assistant = AiConversation::query()->findOrFail($response->json('conversation.id'))
        ->messages()->where('role', 'assistant')->latest()->first();
    $coverage = collect($assistant->metadata['blocks'] ?? [])->firstWhere('type', 'analysis_coverage');

    expect($coverage)->not->toBeNull()
        ->and(collect($coverage['checked'])->firstWhere('label', app(OverdueTitlesProbe::class)->label())['status'])->toBe('attention');
});
