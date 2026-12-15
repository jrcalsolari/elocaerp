<?php

use App\Ai\Agents\ScreenCopilotAgent;
use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Support\ScreenAgentRunner;
use App\Ai\Tools\Entity\CreateEntityRecordTool;
use App\Ai\Tools\Entity\DeleteEntityRecordTool;
use App\Ai\Tools\Entity\DescribeEntityTool;
use App\Ai\Tools\Entity\QueryEntityTool;
use App\Ai\Tools\Entity\UpdateEntityRecordTool;
use App\Enums\EntityType;
use App\Models\AiConversation;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\ProductUnit;
use App\Models\StatusDefinition;
use App\Models\Warehouse;
use App\Services\Ai\AiChatService;
use App\Services\Ai\AiPendingApprovalService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function entityTool(string $toolClass, string $key, array $context = []): object
{
    $spec = app(EntitySpecCatalog::class)->get($key);

    return new $toolClass($spec, AiAssistantContext::fromArray(['route' => $spec->route, ...$context]));
}

function decodeTool(object $tool, array $arguments): array
{
    return json_decode((string) $tool->handle(new Request($arguments)), true);
}

test('telas do catálogo usam o copiloto genérico com as tools da entidade', function () {
    $registry = app(ScreenAgentRegistry::class);
    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);

    foreach (array_keys(app(EntitySpecCatalog::class)->all()) as $key) {
        expect($registry->get($key)->makeAgent(auth()->user(), $context, []))->toBeInstanceOf(ScreenCopilotAgent::class);
    }

    $tools = collect($registry->get('cost-centers')->makeAgent(auth()->user(), $context, [])->tools())
        ->map(fn ($tool) => class_basename($tool))->all();

    expect($tools)->toContain('QueryEntityTool', 'CreateEntityRecordTool', 'UpdateEntityRecordTool')
        ->not->toContain('DeleteEntityRecordTool', 'LookupRelatedTool');
});

test('consulta do agente aplica o mesmo TQL e busca da tela', function () {
    CostCenter::query()->create(['code' => 'INAT1', 'name' => 'Inativo um', 'active' => false]);
    CostCenter::query()->create(['code' => 'ATV1', 'name' => 'Ativo um', 'active' => true]);

    $inactive = decodeTool(entityTool(QueryEntityTool::class, 'cost-centers'), ['tql' => 'active = false']);
    $search = decodeTool(entityTool(QueryEntityTool::class, 'cost-centers'), ['search' => 'ATV1']);
    $invalid = decodeTool(entityTool(QueryEntityTool::class, 'cost-centers'), ['tql' => 'campo_que_nao_existe = 1']);

    expect($inactive['total'])->toBe(CostCenter::query()->where('active', false)->count())
        ->and(collect($inactive['rows'])->pluck('code'))->toContain('INAT1')->not->toContain('ATV1')
        ->and(collect($search['rows'])->pluck('code')->all())->toBe(['ATV1'])
        ->and($invalid)->toHaveKey('error');
});

test('cadastro valida com o FormRequest da tela antes de pedir confirmação', function () {
    CostCenter::query()->create(['code' => 'DUP', 'name' => 'Existente']);
    $tool = entityTool(CreateEntityRecordTool::class, 'cost-centers');

    $duplicate = new Request(['payload' => ['code' => 'DUP', 'name' => 'Repetido']]);
    $valid = new Request(['payload' => ['code' => 'NOVO1', 'name' => 'Novo centro']]);

    expect($tool->shouldRequestApproval($duplicate))->toBeNull()
        ->and(json_decode((string) $tool->handle($duplicate), true)['details'])->toHaveKey('code')
        ->and($tool->shouldRequestApproval($valid))->toBeInstanceOf(Approval::class);

    $created = json_decode((string) $tool->handle($valid), true);

    expect($created['success'])->toBeTrue()
        ->and($created['remember']['type'])->toBe('cost_center')
        ->and(CostCenter::query()->where('code', 'NOVO1')->exists())->toBeTrue();
});

test('alteração parcial mantém os demais campos e respeita a unicidade ignorando o próprio registro', function () {
    $center = CostCenter::query()->create(['code' => 'ALT1', 'name' => 'Antes']);
    $tool = entityTool(UpdateEntityRecordTool::class, 'cost-centers');

    $result = decodeTool($tool, ['id' => $center->id, 'payload' => ['name' => 'Depois']]);

    expect($result['success'] ?? false)->toBeTrue()
        ->and($center->fresh()->name)->toBe('Depois')
        ->and($center->fresh()->code)->toBe('ALT1');
});

test('depósito usa as regras da tela: filial obrigatória', function () {
    $result = decodeTool(entityTool(CreateEntityRecordTool::class, 'warehouses'), [
        'payload' => ['code' => 'DEPX', 'name' => 'Depósito sem filial'],
    ]);

    expect($result['details'])->toHaveKey('branch_id')
        ->and(Warehouse::query()->where('code', 'DEPX')->exists())->toBeFalse();
});

test('fluxo completo no drawer: agente propõe, cartão mostra a entidade e a confirmação grava e lembra', function () {
    ScreenCopilotAgent::fake([
        new ToolCall('call_1', 'CreateEntityRecordTool', ['payload' => ['code' => 'MKT', 'name' => 'Marketing']]),
        'Preparei o cadastro do centro Marketing; confirme no cartão.',
    ]);

    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);
    $chat = app(AiChatService::class);
    $conversation = $chat->findOrCreateConversation(auth()->user(), $context);

    $chat->processMessage($conversation, auth()->user(), 'Cadastre o centro de custo MKT Marketing', $context);
    $pending = $conversation->fresh()->pending_approvals;

    expect($pending)->toHaveCount(1)
        ->and($pending[0]['action_label'])->toBe('Cadastrar centro de custo')
        ->and(collect($pending[0]['preview'])->pluck('value'))->toContain('Marketing')
        ->and(CostCenter::query()->where('code', 'MKT')->exists())->toBeFalse();

    $chat->confirmPendingApprovals($conversation->fresh(), auth()->user(), $context);

    $center = CostCenter::query()->where('code', 'MKT')->first();

    expect($center)->not->toBeNull()
        ->and($conversation->fresh()->context['entities']['cost_center']['id'])->toBe($center->id);
});

test('permissões de cada entidade do copiloto são as mesmas das rotas da tela', function () {
    $routeMap = require base_path('app/Authorization/generated/route_permissions.php');
    $operations = ['view' => 'index', 'create' => 'store', 'update' => 'update', 'delete' => 'destroy'];

    foreach (app(EntitySpecCatalog::class)->all() as $spec) {
        $prefix = str_replace('.index', '.', $spec->route);

        foreach ($operations as $operation => $routeSuffix) {
            if (! array_key_exists($operation, $spec->permissions)) {
                continue;
            }

            $routeName = $operation === 'view' && ! str_ends_with($spec->route, '.index') ? $spec->route : $prefix.$routeSuffix;

            expect($spec->permissions[$operation] ?? null)
                ->toBe($routeMap[$routeName] ?? null, "{$spec->key}.{$operation}");
        }
    }
});

test('alterar e excluir exigem o id explícito e recusam alteração vazia', function () {
    $center = CostCenter::query()->create(['code' => 'IDX1', 'name' => 'Lembrado']);
    $context = ['entities' => ['cost_center' => ['id' => $center->id, 'name' => 'Lembrado']]];

    $withoutId = decodeTool(entityTool(UpdateEntityRecordTool::class, 'cost-centers', $context), ['payload' => ['name' => 'Outro']]);
    $empty = decodeTool(entityTool(UpdateEntityRecordTool::class, 'cost-centers'), ['id' => $center->id, 'payload' => []]);
    $deleteWithoutId = decodeTool(entityTool(DeleteEntityRecordTool::class, 'product-units'), []);

    expect($withoutId)->toHaveKey('error')
        ->and($empty['error'])->toContain('Nenhum campo')
        ->and($deleteWithoutId)->toHaveKey('error')
        ->and($center->fresh()->name)->toBe('Lembrado');
});

test('cartão de confirmação mostra o registro alterado e o nome dos relacionados', function () {
    $warehouse = Warehouse::query()->with('branch')->firstOrFail();
    $context = AiAssistantContext::fromArray(['route' => 'settings.warehouses.index']);

    $preview = app(AiPendingApprovalService::class)->enrichPendingApprovals([[
        'id' => 'call-1',
        'tool' => 'UpdateEntityRecordTool',
        'agent_key' => 'warehouses',
        'arguments' => ['id' => $warehouse->id, 'payload' => ['branch_id' => $warehouse->branch_id, 'active' => false]],
    ]], null, $context)[0]['preview'];

    $values = collect($preview)->pluck('value', 'label');

    expect($values->first())->toBe($warehouse->name)
        ->and($values->values())->toContain($warehouse->branch->name, 'Não');
});

test('modais da tela (edit/show) usam o mesmo copiloto da listagem', function () {
    expect(AiAssistantContext::fromArray(['route' => 'settings.warehouses.edit'])->screenAgentKey())->toBe('warehouses')
        ->and(AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index'])->screenAgentKey())->toBe('cost-centers');
});

test('delegação da GIA: o cartão do subagente fica na conversa da GIA, acumula com o anterior e confirma no agente certo', function () {
    ScreenCopilotAgent::fake([
        new ToolCall('call_1', 'CreateEntityRecordTool', ['payload' => ['code' => 'GIA1', 'name' => 'Pedido pela GIA']]),
        'Preparei o cadastro; confirme no cartão.',
    ]);

    $conversation = AiConversation::query()->create([
        'user_id' => auth()->id(),
        'title' => 'GIA',
        'status' => 'active',
        'context' => ['route' => 'cockpit.index'],
        'pending_approvals' => [['id' => 'anterior', 'tool' => 'CreateEntityRecordTool', 'agent_key' => 'product-units', 'arguments' => ['payload' => ['code' => 'UNGIA', 'name' => 'Unidade GIA']]]],
    ]);
    $runner = app(ScreenAgentRunner::class);

    $response = $runner->run('cost-centers', auth()->user(), $conversation, 'Cadastre o centro GIA1', [], []);
    $runner->persistResult($conversation, $response, AiAssistantContext::fromArray(['route' => 'cockpit.index']), 'cost-centers');
    $pending = $conversation->fresh()->pending_approvals;

    expect($pending)->toHaveCount(2)
        ->and($conversation->fresh()->context['route'])->toBe('cockpit.index')
        ->and($conversation->fresh()->context['delegated_agent'])->toBe('cost-centers')
        ->and($pending[1]['agent_key'])->toBe('cost-centers')
        ->and($pending[1]['action_label'])->toBe('Cadastrar centro de custo');

    app(AiChatService::class)->confirmPendingApprovals($conversation->fresh(), auth()->user(), AiAssistantContext::fromArray(['route' => 'cockpit.index']));

    expect(CostCenter::query()->where('code', 'GIA1')->exists())->toBeTrue()
        ->and(ProductUnit::query()->where('code', 'UNGIA')->exists())->toBeTrue()
        ->and(CostCenter::query()->where('code', 'UNGIA')->exists())->toBeFalse();
});

test('telas com regra própria gravam pelos ganchos da spec: situação inicial é única por módulo', function () {
    $tool = entityTool(CreateEntityRecordTool::class, 'statuses');
    $previous = StatusDefinition::query()->where('entity_type', 'rental')->where('is_initial', true)->first();

    $result = decodeTool($tool, ['payload' => [
        'entity_type' => 'rental', 'base_status' => 'draft', 'key' => 'nova_inicial', 'label' => 'Nova inicial', 'is_initial' => true, 'sort_order' => 99,
    ]]);

    expect($result['success'] ?? false)->toBeTrue()
        ->and(StatusDefinition::query()->where('entity_type', 'rental')->where('is_initial', true)->pluck('key')->all())->toBe(['nova_inicial']);

    if ($previous !== null) {
        expect($previous->fresh()->is_initial)->toBeFalse();
    }
});

test('exclusão respeita a regra da tela: matriz não pode ser excluída', function () {
    $main = Branch::query()->where('is_main', true)->firstOrFail();

    $result = decodeTool(entityTool(DeleteEntityRecordTool::class, 'branches'), ['id' => $main->id]);

    expect($result['error'])->toBe('A filial matriz não pode ser excluída.')
        ->and($main->fresh())->not->toBeNull();
});

test('busca própria da tela e tools extras: situações por nome do módulo, filiais com consulta de CNPJ', function () {
    $label = EntityType::Rental->label();
    $result = decodeTool(entityTool(QueryEntityTool::class, 'statuses'), ['search' => $label]);
    $expected = StatusDefinition::query()->search($label)->count();

    $branchTools = collect(app(ScreenAgentRegistry::class)->get('branches')
        ->makeAgent(auth()->user(), AiAssistantContext::fromArray(['route' => 'branches.index']), [])->tools())
        ->map(fn ($tool) => class_basename($tool));

    expect($result['total'])->toBe($expected)->toBeGreaterThan(0)
        ->and($branchTools)->toContain('LookupCnpjTool', 'LookupCepTool', 'ProposeListFilterTool');
});

test('catálogo central (alíquotas interestaduais) é descrito e consultado na conexão certa', function () {
    $describe = decodeTool(entityTool(DescribeEntityTool::class, 'interstate-rates'), []);
    $query = decodeTool(entityTool(QueryEntityTool::class, 'interstate-rates'), ['limit' => 1]);

    expect(json_encode($describe))->toContain('rate_percent')
        ->and($query)->toHaveKey('total');
});

test('alteração recusa, antes do cartão, campo que o formulário da tela não deixa mudar', function () {
    $status = StatusDefinition::query()->firstOrFail();

    $result = decodeTool(entityTool(UpdateEntityRecordTool::class, 'statuses'), [
        'id' => $status->id,
        'payload' => ['key' => 'chave_nova'],
    ]);

    expect($result['details'])->toHaveKey('key')
        ->and($status->fresh()->key)->toBe($status->key);
});
