<?php

use App\Ai\Capabilities\CapabilityAugmentedAgent;
use App\Ai\Capabilities\CopilotCapabilityRegistry;
use App\Ai\Capabilities\InteractiveTools\InteractiveToolSpec;
use App\Ai\Capabilities\InteractiveTools\InvalidInteractiveToolSpec;
use App\Ai\Support\AiAssistantContext;
use App\Models\AiConversation;
use App\Models\AiInteractiveTool;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Tenancy\TenantMemberSyncService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

/**
 * Calculadora de ROI de equipamento: entradas, um total da empresa (consulta agregada) e resultados encadeados.
 *
 * @return array<string, mixed>
 */
function roiToolSpec(array $overrides = []): array
{
    return array_replace([
        'title' => 'ROI de equipamento',
        'description' => 'Quanto tempo leva para um equipamento se pagar.',
        'inputs' => [
            ['key' => 'custo', 'label' => 'Custo de compra', 'type' => 'currency', 'min' => 0, 'max' => 100000, 'step' => 100, 'default' => 12000],
            ['key' => 'diaria', 'label' => 'Diária', 'type' => 'currency', 'min' => 0, 'max' => 2000, 'step' => 10, 'default' => 150],
            ['key' => 'ocupacao', 'label' => 'Ocupação', 'type' => 'slider', 'format' => 'percent', 'min' => 0, 'max' => 100, 'step' => 5, 'default' => 60],
        ],
        'datasets' => [
            ['key' => 'catalogo', 'label' => 'Produtos cadastrados', 'query' => ['table' => 'products', 'aggregates' => [['fn' => 'count', 'alias' => 'total']]]],
        ],
        'outputs' => [
            ['key' => 'receita_mes', 'label' => 'Receita por mês', 'formula' => 'diaria * 30 * ocupacao / 100', 'format' => 'currency', 'better' => 'higher'],
            ['key' => 'meses_payback', 'label' => 'Meses para se pagar', 'formula' => 'if(receita_mes > 0, custo / receita_mes, 0)', 'better' => 'lower'],
            ['key' => 'produtos', 'label' => 'Produtos no catálogo', 'formula' => 'catalogo_total'],
        ],
        'sections' => [
            ['type' => 'kpis', 'outputs' => ['receita_mes', 'meses_payback']],
            ['type' => 'scenarios', 'title' => 'Ocupação', 'input' => 'ocupacao', 'values' => [40, 60, 80], 'outputs' => ['meses_payback']],
        ],
        'premises' => ['Mês de 30 dias.'],
    ], $overrides);
}

function toolSpecError(array $spec): string
{
    try {
        app(InteractiveToolSpec::class)->normalize($spec);
    } catch (InvalidInteractiveToolSpec $exception) {
        return $exception->getMessage();
    }

    return '';
}

function toolUser(string $roleName, array $permissions): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'is_master' => false]);
    tenant()->users()->syncWithoutDetaching([$user->id]);
    app(TenantMemberSyncService::class)->upsertForTenant(tenant()->getKey(), $user);
    $role = Role::query()->firstOrCreate(['name' => $roleName, 'guard_name' => 'web'], ['id' => (string) Str::uuid()]);
    $role->syncPermissions($permissions);
    $user->syncRoles([$role->name]);

    return $user;
}

function savedTool(User $owner, string $visibility = AiInteractiveTool::VISIBILITY_PRIVATE): AiInteractiveTool
{
    $spec = app(InteractiveToolSpec::class)->normalize(roiToolSpec());

    return AiInteractiveTool::query()->create([
        'name' => $spec['title'],
        'description' => $spec['description'],
        'spec' => $spec,
        'owner_user_id' => $owner->id,
        'visibility' => $visibility,
    ]);
}

test('definição recusa fórmula com variável desconhecida, componente fora da lista e consulta que não é agregada', function () {
    expect(toolSpecError(roiToolSpec(['outputs' => [['key' => 'lucro', 'formula' => 'receita - despesa_secreta']]])))->toContain('lucro')
        ->and(toolSpecError(roiToolSpec(['outputs' => [['key' => 'x', 'formula' => 'fetch("/x")']]])))->toContain('recusada')
        ->and(toolSpecError(roiToolSpec(['sections' => [['type' => 'iframe']]])))->toContain('Componente não permitido')
        ->and(toolSpecError(roiToolSpec(['datasets' => [['key' => 'bruto', 'query' => 'SELECT * FROM users']]])))->toContain('nunca SQL')
        ->and(toolSpecError(roiToolSpec(['datasets' => [['key' => 'lista', 'query' => ['table' => 'partners', 'select' => ['partners.name'], 'aggregates' => [['fn' => 'count', 'alias' => 'n']]]]]])))->toContain('só pode devolver totais');
});

test('números da empresa vêm de consultas, não de texto digitado pelo modelo', function () {
    $percentFraction = roiToolSpec(['inputs' => [['key' => 'ocupacao', 'type' => 'percent', 'min' => 0, 'max' => 1, 'default' => 0.7]], 'outputs' => [['key' => 'x', 'formula' => 'ocupacao']], 'sections' => []]);
    $moneyInCard = roiToolSpec(['sections' => [['type' => 'cards', 'items' => [['title' => 'Diária', 'text' => 'Diária média observada: R$ 244,62']]]]]);
    $unknownSource = roiToolSpec(['inputs' => [['key' => 'diaria', 'type' => 'currency', 'max' => 100, 'default_from' => 'locacoes_media']]]);

    expect(toolSpecError($percentFraction))->toContain('escala 0–100')
        ->and(toolSpecError($moneyInCard))->toContain('valores em reais')
        ->and(toolSpecError($unknownSource))->toContain('default_from');

    $specs = app(InteractiveToolSpec::class);
    $spec = $specs->normalize(roiToolSpec(['inputs' => [
        ['key' => 'diaria', 'label' => 'Diária', 'type' => 'number', 'min' => 0, 'max' => 1, 'default_from' => 'catalogo_total'],
        ['key' => 'custo', 'type' => 'currency', 'max' => 100000, 'default' => 12000],
        ['key' => 'ocupacao', 'type' => 'slider', 'max' => 100, 'default' => 60],
    ]]));
    $diaria = collect($specs->render($spec, auth()->user())['inputs'])->firstWhere('key', 'diaria');
    $total = (float) Product::query()->count();

    expect($total)->toBeGreaterThan(1.0);

    $rendered = $specs->render($spec, auth()->user());

    expect($rendered['origins']['catalogo_total'])->toBe('Quantidade de registros de products.')
        ->and($diaria['default'])->toEqual($total)
        ->and($diaria['max'])->toBeGreaterThanOrEqual($total);
});

test('definição remove HTML dos textos', function () {
    $spec = app(InteractiveToolSpec::class)->normalize(roiToolSpec(['title' => '<script>alert(1)</script>ROI <b>real</b>']));

    expect($spec['title'])->toBe('alert(1)ROI real');
});

test('criar ferramenta entrega o bloco com dados da empresa e salva só a partir da própria conversa', function () {
    $panel = app(CopilotCapabilityRegistry::class)->forPanel(auth()->user(), AiAssistantContext::fromArray(['route' => 'products.index']));

    expect(collect($panel['all'])->firstWhere('key', 'create_tool'))->toMatchArray(['available' => true, 'section' => 'creation'])
        ->and($panel['saved_tools'])->toBe(['enabled' => true, 'can_create' => true, 'can_share' => true]);

    CapabilityAugmentedAgent::fake([
        new ToolCall('call_1', 'PresentCopilotResultTool', ['blocks' => json_encode([['type' => 'interactive_tool', 'spec' => roiToolSpec()]])]),
    ]);

    $response = $this->postJson(route('ai.chat.capabilities.run', 'create_tool'), [
        'context' => ['route' => 'products.index'],
        'input' => ['question' => 'Calculadora de ROI de um equipamento'],
    ])->assertOk();

    $conversation = AiConversation::query()->findOrFail($response->json('conversation.id'));
    $message = $conversation->messages()->where('role', 'assistant')->latest()->first();
    $blockIndex = collect($message->metadata['blocks'])->search(fn (array $block) => $block['type'] === 'interactive_tool');
    $block = $message->metadata['blocks'][$blockIndex];

    expect($block['baseline']['catalogo_total'])->toEqual((float) Product::query()->count())
        ->and($block['unavailable'])->toBe([]);

    $this->postJson(route('ai.tools.store'), [
        'conversation_id' => $conversation->id,
        'message_id' => $message->id,
        'block_index' => $blockIndex,
    ])->assertCreated()->assertJsonPath('tool.name', 'ROI de equipamento')->assertJsonPath('tool.visibility', 'private');

    $this->actingAs(toolUser('outro-criador', ['ai.use', 'ai.tools.create']));

    $this->postJson(route('ai.tools.store'), [
        'conversation_id' => $conversation->id,
        'message_id' => $message->id,
        'block_index' => $blockIndex,
    ])->assertNotFound();
});

test('consultas da ferramenta rodam com as permissões de quem abre', function () {
    $tool = savedTool(auth()->user(), AiInteractiveTool::VISIBILITY_COMPANY);

    $this->actingAs(toolUser('sem-produtos', ['ai.use']));

    $block = $this->getJson(route('ai.tools.show', $tool))->assertOk()->json('block');

    expect($block['baseline']['catalogo_total'])->toBeNull()
        ->and($block['unavailable'])->toHaveCount(1)
        ->and($block['saved_tool']['is_owner'])->toBeFalse();
});

test('dono e visibilidade valem para listar, abrir, compartilhar e remover', function () {
    $owner = auth()->user();
    $private = savedTool($owner);
    $colleague = toolUser('colega', ['ai.use', 'ai.tools.create', 'ai.tools.share']);

    $this->actingAs($colleague);
    $this->getJson(route('ai.tools.index'))->assertOk()->assertJsonCount(0, 'tools');
    $this->getJson(route('ai.tools.show', $private))->assertNotFound();
    $this->postJson(route('ai.tools.share', $private), ['visibility' => 'company'])->assertForbidden();
    $this->deleteJson(route('ai.tools.destroy', $private))->assertForbidden();

    $this->actingAs($owner);
    $this->postJson(route('ai.tools.share', $private), ['visibility' => 'company'])->assertOk()->assertJsonPath('tool.visibility', 'company');

    $this->actingAs($colleague);
    $this->getJson(route('ai.tools.index'))->assertOk()->assertJsonPath('tools.0.id', $private->id)->assertJsonPath('tools.0.is_owner', false);
    $this->deleteJson(route('ai.tools.destroy', $private))->assertForbidden();

    $this->actingAs($owner);
    $this->deleteJson(route('ai.tools.destroy', $private))->assertOk();

    expect(AiInteractiveTool::query()->find($private->id))->toBeNull()
        ->and(AiInteractiveTool::withTrashed()->find($private->id))->not->toBeNull();
});

test('compartilhar exige permissão própria e criar ferramenta some sem permissão', function () {
    $user = toolUser('so-cria', ['ai.use', 'ai.tools.create', 'products.view']);
    $tool = savedTool($user);

    $this->actingAs($user);
    $this->postJson(route('ai.tools.share', $tool), ['visibility' => 'company'])->assertForbidden();

    $this->actingAs(toolUser('so-usa', ['ai.use', 'products.view']));
    $panel = app(CopilotCapabilityRegistry::class)->forPanel(auth()->user(), AiAssistantContext::fromArray(['route' => 'products.index']));

    expect(collect($panel['all'])->firstWhere('key', 'create_tool')['available'])->toBeFalse();
    $this->postJson(route('ai.chat.capabilities.run', 'create_tool'), [
        'context' => ['route' => 'products.index'],
        'input' => ['question' => 'Calculadora de ROI'],
    ])->assertForbidden();
});
