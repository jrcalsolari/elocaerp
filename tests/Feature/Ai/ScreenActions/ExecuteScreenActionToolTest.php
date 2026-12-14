<?php

use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CommercialDocumentScreens;
use App\Ai\Support\ScreenActions\ScreenActionApprovalPreview;
use App\Ai\Support\ScreenActions\ScreenActionCatalog;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Support\ScreenApprovalExecutor;
use App\Ai\Tools\ScreenActions\DescribeScreenActionTool;
use App\Ai\Tools\ScreenActions\ExecuteScreenActionTool;
use App\Ai\Tools\ScreenActions\LookupRecordsTool;
use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Operation\InspectionService;
use App\Services\Tenancy\TenantMemberSyncService;
use App\Support\Status\StatusBehaviorResolver;
use App\Support\Status\StatusModuleRegistry;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function salesContext(array $extra = []): AiAssistantContext
{
    return AiAssistantContext::fromArray(['route' => 'operation.sales.index', ...$extra]);
}

/**
 * @return array{client: Partner, product: Product, warehouse: Warehouse}
 */
function saleFixtures(): array
{
    $warehouse = Warehouse::query()->where('active', true)->firstOrFail();
    $product = Product::query()->create([
        'sku' => 'IA-ACAO-'.uniqid(),
        'name' => 'Parafuso sextavado IA',
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'status' => 'active',
        'sale_price' => 25,
    ]);
    StockBalance::query()->updateOrCreate(
        ['product_id' => $product->id, 'warehouse_id' => $warehouse->id],
        ['quantity' => 10, 'reserved_quantity' => 0],
    );

    return [
        'client' => Partner::query()->where('is_client', true)->firstOrFail(),
        'product' => $product,
        'warehouse' => $warehouse,
    ];
}

function salePayload(array $fixtures, array $overrides = []): array
{
    return [
        'partner_id' => $fixtures['client']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'items' => [['product_id' => $fixtures['product']->id, 'quantity' => 2]],
        ...$overrides,
    ];
}

function actionRequest(string $action, array $payload = [], ?string $recordId = null): Request
{
    return new Request(array_filter([
        'action' => $action,
        'record_id' => $recordId,
        'payload' => $payload,
        'summary' => 'Ação do teste',
    ], fn ($value) => $value !== null));
}

function restrictedSalesViewer(): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'is_master' => false]);
    tenant()->users()->syncWithoutDetaching([$user->id]);
    app(TenantMemberSyncService::class)->upsertForTenant(tenant()->getKey(), $user);
    $role = Role::query()->firstOrCreate(['name' => 'so-ver-vendas', 'guard_name' => 'web'], ['id' => (string) Str::uuid()]);
    $role->syncPermissions(['ai.use', 'commercial.sales.view']);
    $user->syncRoles([$role->name]);

    return $user;
}

test('o catálogo descobre as ações da tela de vendas pelas rotas e esconde lote e exportação', function () {
    $actions = array_keys(app(ScreenActionCatalog::class)->forScreen('operation.sales.index'));

    expect($actions)->toContain('operation.sales.store', 'operation.sales.update', 'operation.sales.transition', 'operation.sales.bill', 'commercial.documents.cancel')
        ->not->toContain('operation.sales.export', 'commercial.documents.bulk-cancel', 'commercial.documents.attachments.store');
});

test('o catálogo só lista as ações que o perfil do usuário pode executar', function () {
    $this->actingAs(restrictedSalesViewer());

    $actions = array_keys(app(ScreenActionCatalog::class)->forScreen('operation.sales.index'));

    expect($actions)->not->toContain('operation.sales.store', 'operation.sales.transition', 'operation.sales.bill');
});

test('descrever a criação de venda traz os campos do FormRequest com obrigatórios e relações', function () {
    $result = json_decode((string) (new DescribeScreenActionTool(salesContext()))->handle(new Request(['action' => 'operation.sales.store'])), true);

    expect($result['fields']['partner_id'])->toMatchArray(['required' => true])
        ->and($result['fields']['partner_id']['relation']['table'])->toBe('partners')
        ->and($result['fields']['items']['type'])->toBe('array')
        ->and($result['fields']['items']['item_fields']['product_id']['relation']['table'])->toBe('products')
        ->and($result['fields']['items']['item_fields']['quantity']['required'])->toBeTrue();
});

test('a busca de relação acha o produto pelo nome', function () {
    $fixtures = saleFixtures();

    $result = json_decode((string) (new LookupRecordsTool(salesContext()))->handle(new Request([
        'action' => 'operation.sales.store',
        'field' => 'items.*.product_id',
        'query' => 'Parafuso sextavado IA',
    ])), true);

    expect($result['total_matches'])->toBe(1)
        ->and($result['candidates'][0]['id'])->toBe($fixtures['product']->id);
});

test('a busca acha o produto com o nome no plural e as palavras fora de ordem', function () {
    $fixtures = saleFixtures();

    $result = json_decode((string) (new LookupRecordsTool(salesContext()))->handle(new Request([
        'action' => 'operation.sales.store',
        'field' => 'items.*.product_id',
        'query' => 'parafusos IA sextavados',
    ])), true);

    expect($result['total_matches'])->toBe(1)
        ->and($result['candidates'][0]['id'])->toBe($fixtures['product']->id);
});

test('a busca do bem no envio só oferece bens que podem sair', function () {
    $available = Asset::query()->where('status', 'available')->whereNotNull('serial_number')->firstOrFail();
    $withClient = Asset::query()->where('product_id', $available->product_id)->whereKeyNot($available->id)->firstOrFail();
    $withClient->update(['status' => 'with_client']);

    $result = json_decode((string) (new LookupRecordsTool(AiAssistantContext::fromArray(['route' => 'operation.shipments.index'])))->handle(new Request([
        'action' => 'operation.shipments.store',
        'field' => 'items.*.asset_id',
        'filters' => ['product_id' => $available->product_id],
        'limit' => 20,
    ])), true);

    expect(collect($result['candidates'])->pluck('id'))->toContain($available->id)
        ->not->toContain($withClient->id);
});

test('a busca recusa campo que não é relação da ação', function () {
    $result = json_decode((string) (new LookupRecordsTool(salesContext()))->handle(new Request([
        'action' => 'operation.sales.store',
        'field' => 'notes',
        'query' => 'x',
    ])), true);

    expect($result['error'])->toContain('não é uma relação')
        ->and($result)->not->toHaveKey('candidates');
});

test('payload inválido não abre cartão e devolve os erros do FormRequest da tela', function () {
    $tool = new ExecuteScreenActionTool(salesContext());
    $request = actionRequest('operation.sales.store', ['items' => []]);
    $before = CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->count();

    $approval = $tool->shouldRequestApproval($request);
    $result = json_decode((string) $tool->handle($request), true);

    expect($approval)->toBeNull()
        ->and($result['field_errors'])->toHaveKeys(['partner_id', 'items'])
        ->and(CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->count())->toBe($before);
});

test('regra do Service é pega no ensaio e não abre cartão nem grava', function () {
    $fixtures = saleFixtures();
    $tool = new ExecuteScreenActionTool(salesContext());
    $request = actionRequest('operation.sales.store', salePayload($fixtures, ['warehouse_id' => null]));
    $before = CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->count();

    $approval = $tool->shouldRequestApproval($request);

    expect($approval)->toBeNull()
        ->and((string) $tool->handle($request))->toContain('depósito')
        ->and(CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->count())->toBe($before);
});

test('venda válida pede confirmação e só grava depois de confirmada, pelo mesmo caminho da tela', function () {
    $fixtures = saleFixtures();
    $request = actionRequest('operation.sales.store', salePayload($fixtures));
    $before = CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->count();

    $approval = (new ExecuteScreenActionTool(salesContext()))->shouldRequestApproval($request);
    $countAfterApprovalRequest = CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->count();
    $result = app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => $request->toArray(),
    ], salesContext());

    $sale = CommercialDocument::query()->with(['items', 'customer'])->find($result['record_id']);
    expect($approval)->toBeInstanceOf(Approval::class)
        ->and($countAfterApprovalRequest)->toBe($before)
        ->and($result['success'])->toBeTrue()
        ->and($result['message'])->toContain('registrada')
        ->and($result['ui_actions'])->toContain(['type' => 'open_workspace_record', 'route' => 'operation.sales.index', 'record_id' => $sale->id])
        ->and($sale->type)->toBe(CommercialDocumentType::Sale)
        ->and($sale->customer->partner_id)->toBe($fixtures['client']->id)
        ->and($sale->items->first()->product_id)->toBe($fixtures['product']->id)
        ->and((float) $sale->items->first()->quantity)->toBe(2.0)
        ->and((float) $sale->items->first()->unit_price)->toBe(25.0)
        ->and((float) $sale->total)->toBe(50.0)
        ->and(session()->has('success'))->toBeFalse();
});

test('transição usa o nome da situação dito pelo usuário e recusa transição indisponível sem cartão', function () {
    $fixtures = saleFixtures();
    $created = app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => actionRequest('operation.sales.store', salePayload($fixtures))->toArray(),
    ], salesContext());
    $describe = json_decode((string) (new DescribeScreenActionTool(salesContext()))->handle(new Request([
        'action' => 'operation.sales.transition',
        'record_id' => $created['record_id'],
    ])), true);
    $target = $describe['record']['available_transitions'][0];
    $tool = new ExecuteScreenActionTool(salesContext());

    $invalid = $tool->shouldRequestApproval(actionRequest('operation.sales.transition', ['status' => 'situacao-inexistente'], $created['record_id']));
    $result = $tool->handle(actionRequest('operation.sales.transition', ['status' => mb_strtoupper($target['label'])], $created['record_id']));

    $status = CommercialDocument::query()->find($created['record_id'])->status;
    expect($invalid)->toBeNull()
        ->and(json_decode((string) $result, true)['success'])->toBeTrue()
        ->and($status instanceof BackedEnum ? $status->value : $status)->toBe($target['value']);
});

test('perfil sem permissão não recebe cartão nem consegue executar a ação', function () {
    $fixtures = saleFixtures();
    $this->actingAs(restrictedSalesViewer());
    $tool = new ExecuteScreenActionTool(salesContext());
    $request = actionRequest('operation.sales.store', salePayload($fixtures));

    $approval = $tool->shouldRequestApproval($request);
    $result = json_decode((string) $tool->handle($request), true);

    expect($approval)->toBeNull()
        ->and($result['error'])->toContain('não existe nesta tela ou seu perfil não pode')
        ->and($result['available_actions'])->not->toContain('operation.sales.store');
});

test('o cartão mostra nomes no lugar dos ids e o resumo pedido pelo agente', function () {
    $fixtures = saleFixtures();
    $arguments = [...actionRequest('operation.sales.store', salePayload($fixtures))->toArray(), 'summary' => 'Criar venda com 2 parafusos'];
    $preview = app(ScreenActionApprovalPreview::class);

    $rows = collect($preview->rows($arguments, salesContext()))->pluck('value')->implode(' | ');
    $meta = $preview->meta($arguments, salesContext());

    expect($rows)->toContain($fixtures['client']->name, 'Parafuso sextavado IA')
        ->not->toContain($fixtures['client']->id)
        ->and($meta['action_label'])->toBe('Criar venda com 2 parafusos');
});

test('o cartão identifica o bem seriado pelo número de série', function () {
    $asset = Asset::query()->whereNotNull('serial_number')->firstOrFail();
    $arguments = actionRequest('operation.shipments.store', [
        'commercial_document_id' => (string) Str::uuid(),
        'items' => [['product_id' => $asset->product_id, 'asset_id' => $asset->id, 'quantity' => 1]],
    ])->toArray();

    $rows = collect(app(ScreenActionApprovalPreview::class)->rows($arguments, AiAssistantContext::fromArray(['route' => 'operation.shipments.index'])))->pluck('value')->implode(' | ');

    expect($rows)->toContain($asset->serial_number)
        ->not->toContain($asset->id);
});

test('o cartão identifica registro sem número próprio pelo documento pai', function () {
    $fixtures = saleFixtures();
    $rental = app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => actionRequest('commercial.rentals.store', [
            'partner_id' => $fixtures['client']->id,
            'warehouse_id' => $fixtures['warehouse']->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
            'items' => [['product_id' => $fixtures['product']->id, 'quantity' => 1]],
        ])->toArray(),
    ], AiAssistantContext::fromArray(['route' => 'commercial.rentals.index']));
    $rentalDocument = CommercialDocument::query()->with('billingCycles')->findOrFail($rental['record_id']);
    $arguments = ['action' => 'fiscal.billing.generate', 'record_id' => $rentalDocument->billingCycles->first()->id, 'payload' => [], 'summary' => 'Faturar ciclo'];

    $rows = collect(app(ScreenActionApprovalPreview::class)->rows($arguments, AiAssistantContext::fromArray(['route' => 'fiscal.billing.index'])));

    expect($rows->firstWhere('label', 'Registro')['value'])->toBe($rentalDocument->number.' · 1');
});

test('a mensagem de falha ao confirmar o cartão traz os motivos da tela', function () {
    $executor = app(ScreenApprovalExecutor::class);
    $result = $executor->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => actionRequest('operation.sales.store', ['partner_id' => saleFixtures()['client']->id])->toArray(),
    ], salesContext());

    expect($executor->resultMessage($result, 'ExecuteScreenActionTool'))
        ->toContain($result['error'])
        ->toContain('- Adicione pelo menos um produto.');
});

test('o cartão de ação com efeito externo traz aviso reforçado', function () {
    $arguments = ['action' => 'operation.sales.bill', 'record_id' => (string) Str::uuid(), 'payload' => [], 'summary' => 'Faturar venda'];

    $rows = app(ScreenActionApprovalPreview::class)->rows($arguments, salesContext());

    expect(collect($rows)->pluck('label'))->toContain('Atenção');
});

test('todo copiloto de documentos e de cadastro com ações na tela expõe a execução de ações', function () {
    $registry = app(ScreenAgentRegistry::class);
    $catalog = app(ScreenActionCatalog::class);
    $screens = collect(CommercialDocumentScreens::types())
        ->map(fn (string $type) => ['agent' => 'commercial-documents', 'route' => CommercialDocumentScreens::screenForType($type)['route']])
        ->merge(collect(app(EntitySpecCatalog::class)->all())->map(fn ($spec, string $key) => ['agent' => $key, 'route' => $spec->route]));

    $missing = $screens->filter(function (array $screen) use ($registry, $catalog) {
        $context = AiAssistantContext::fromArray(['route' => $screen['route']]);
        $tools = collect($registry->get($screen['agent'])->makeAgent(auth()->user(), $context, [])->tools())->map(fn ($tool) => class_basename($tool));
        $hasOwnWrites = $tools->contains(fn (string $tool) => preg_match('/^(Create|Update|Delete)EntityRecordTool$/', $tool) === 1);

        return $catalog->forScreen($screen['route']) !== [] && ! $tools->contains('ExecuteScreenActionTool') && ! $hasOwnWrites;
    })->pluck('route')->values()->all();

    expect($missing)->toBe([]);
});

test('converter documento que não é orçamento sem tipo de destino volta erro de validação sem cartão', function () {
    $fixtures = saleFixtures();
    $created = app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => actionRequest('operation.sales.store', salePayload($fixtures))->toArray(),
    ], salesContext());
    $tool = new ExecuteScreenActionTool(salesContext());
    $request = actionRequest('commercial.documents.convert', [], $created['record_id']);

    $approval = $tool->shouldRequestApproval($request);
    $result = json_decode((string) $tool->handle($request), true);

    expect($approval)->toBeNull()
        ->and($result['field_errors'])->toHaveKey('target_type');
});

test('a busca acha registro sem identificador próprio pelo número do documento pai', function () {
    $fixtures = saleFixtures();
    $run = fn (string $route, string $action, array $payload, ?string $recordId = null) => app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => actionRequest($action, $payload, $recordId)->toArray(),
    ], AiAssistantContext::fromArray(['route' => $route]));
    $rental = $run('commercial.rentals.index', 'commercial.rentals.store', [
        'partner_id' => $fixtures['client']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(10)->toDateString(),
        'items' => [['product_id' => $fixtures['product']->id, 'quantity' => 2]],
    ]);
    $run('commercial.rentals.index', 'commercial.rentals.transition', ['status' => 'approved'], $rental['record_id']);
    $items = fn (int $quantity) => [['product_id' => $fixtures['product']->id, 'quantity' => $quantity]];
    $run('operation.shipments.index', 'operation.shipments.store', ['commercial_document_id' => $rental['record_id'], 'warehouse_id' => $fixtures['warehouse']->id, 'items' => $items(2)]);
    $return = $run('operation.rental-returns.index', 'operation.rental-returns.store', ['commercial_document_id' => $rental['record_id'], 'warehouse_id' => $fixtures['warehouse']->id, 'items' => $items(1)]);
    $rentalNumber = CommercialDocument::query()->whereKey($rental['record_id'])->value('number');

    $result = json_decode((string) (new LookupRecordsTool(AiAssistantContext::fromArray(['route' => 'operation.inspections.index'])))->handle(new Request([
        'action' => 'operation.inspections.store',
        'field' => 'return_id',
        'query' => $rentalNumber,
    ])), true);

    expect($result['total_matches'])->toBe(1)
        ->and($result['candidates'][0]['id'])->toBe($return['record_id'])
        ->and($result['candidates'][0]['origin_document'])->toBe($rentalNumber);
});

test('a busca de registro da tela segue sozinha para o campo de relação quando o termo é de outro documento', function () {
    $fixtures = saleFixtures();
    $rental = app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => actionRequest('commercial.rentals.store', [
            'partner_id' => $fixtures['client']->id,
            'warehouse_id' => $fixtures['warehouse']->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
            'items' => [['product_id' => $fixtures['product']->id, 'quantity' => 1]],
        ])->toArray(),
    ], AiAssistantContext::fromArray(['route' => 'commercial.rentals.index']));
    $rentalNumber = CommercialDocument::query()->whereKey($rental['record_id'])->value('number');

    $result = json_decode((string) (new LookupRecordsTool(AiAssistantContext::fromArray(['route' => 'operation.shipments.index'])))->handle(new Request([
        'target' => 'record',
        'query' => $rentalNumber,
    ])), true);

    expect($result['candidates'][0]['id'])->toBe($rental['record_id'])
        ->and($result['found_via'])->toBe(['action' => 'operation.shipments.store', 'field' => 'commercial_document_id']);
});

test('equipamento de produto que não é serializado volta erro de validação sem cartão', function () {
    $fixtures = saleFixtures();
    $assetType = AssetType::query()->firstOrFail();
    $request = actionRequest('products.equipments.store', [
        'product_id' => $fixtures['product']->id,
        'asset_type_id' => $assetType->id,
        'serial_number' => 'IA-SERIE-001',
    ]);

    $tool = new ExecuteScreenActionTool(AiAssistantContext::fromArray(['route' => 'products.equipments.index']));
    $result = json_decode((string) $tool->handle($request), true);

    expect($tool->shouldRequestApproval($request))->toBeNull()
        ->and($result['field_errors'])->toHaveKey('product_id');
});

test('datas relativas viram data exata no cartão e na gravação, sem o modelo calcular calendário', function () {
    $this->travelTo(Carbon\Carbon::parse('2026-12-12 10:00'));
    $fixtures = saleFixtures();
    $context = AiAssistantContext::fromArray(['route' => 'commercial.rentals.index']);
    $arguments = actionRequest('commercial.rentals.store', [
        'partner_id' => $fixtures['client']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'start_date' => 'tomorrow',
        'end_date' => 'tomorrow +30 days',
        'items' => [['product_id' => $fixtures['product']->id, 'quantity' => 1]],
    ])->toArray();

    $rows = collect(app(ScreenActionApprovalPreview::class)->rows($arguments, $context))->pluck('value', 'label');
    $result = app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => $arguments,
    ], $context);
    $rental = CommercialDocument::query()->find($result['record_id']);

    expect($rows['Data de início'])->toBe('13/12/2026')
        ->and($rows['Data de término'])->toBe('12/01/2027')
        ->and($rental->start_date->toDateString())->toBe('2026-12-13')
        ->and($rental->end_date->toDateString())->toBe('2027-01-12');
});

test('campo que a ação não declara volta erro com os campos aceitos e não abre cartão', function () {
    $fixtures = saleFixtures();
    $request = actionRequest('operation.service-orders.store', [
        'partner_id' => $fixtures['client']->id,
        'title' => 'Betoneira parou de girar',
    ]);

    $tool = new ExecuteScreenActionTool(AiAssistantContext::fromArray(['route' => 'operation.service-orders.index']));
    $result = json_decode((string) $tool->handle($request), true);

    expect($tool->shouldRequestApproval($request))->toBeNull()
        ->and($result['error'])->toContain('title')
        ->and($result['accepted_fields'])->toContain('partner_id', 'notes');
});

test('o cartão da vistoria mostra o retorno pelo número da locação e a quantidade sem casas vazias', function () {
    $fixtures = saleFixtures();
    $run = fn (string $route, string $action, array $payload, ?string $recordId = null) => app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => actionRequest($action, $payload, $recordId)->toArray(),
    ], AiAssistantContext::fromArray(['route' => $route]));
    $rental = $run('commercial.rentals.index', 'commercial.rentals.store', [
        'partner_id' => $fixtures['client']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(10)->toDateString(),
        'items' => [['product_id' => $fixtures['product']->id, 'quantity' => 2]],
    ]);
    $run('commercial.rentals.index', 'commercial.rentals.transition', ['status' => 'approved'], $rental['record_id']);
    $items = [['product_id' => $fixtures['product']->id, 'quantity' => '2.0000']];
    $run('operation.shipments.index', 'operation.shipments.store', ['commercial_document_id' => $rental['record_id'], 'warehouse_id' => $fixtures['warehouse']->id, 'items' => $items]);
    $return = $run('operation.rental-returns.index', 'operation.rental-returns.store', ['commercial_document_id' => $rental['record_id'], 'warehouse_id' => $fixtures['warehouse']->id, 'items' => $items]);
    $rentalNumber = CommercialDocument::query()->whereKey($rental['record_id'])->value('number');
    $preview = app(ScreenActionApprovalPreview::class);

    $inspectionRows = collect($preview->rows(actionRequest('operation.inspections.store', ['return_id' => $return['record_id']])->toArray(), AiAssistantContext::fromArray(['route' => 'operation.inspections.index'])));
    $returnRows = collect($preview->rows(actionRequest('operation.rental-returns.store', ['commercial_document_id' => $rental['record_id'], 'items' => $items])->toArray(), AiAssistantContext::fromArray(['route' => 'operation.rental-returns.index'])));

    expect($inspectionRows->firstWhere('label', 'Retorno')['value'])->toBe($rentalNumber)
        ->and($returnRows->pluck('value')->implode(' | '))->toContain('Quantidade: 2')
        ->not->toContain('2.0000');
});

test('a busca acha a vistoria pelo número de série do bem vistoriado', function () {
    $asset = Asset::query()->whereNotNull('serial_number')->firstOrFail();
    $inspection = app(InspectionService::class)->create(['asset_id' => $asset->id]);

    $result = json_decode((string) (new LookupRecordsTool(AiAssistantContext::fromArray(['route' => 'operation.inspections.index'])))->handle(new Request([
        'target' => 'record',
        'query' => $asset->serial_number,
    ])), true);

    expect($result['candidates'][0]['id'])->toBe($inspection->id);
});

test('o cartão mostra a nova situação pelo nome cadastrado, não pela chave técnica', function () {
    $asset = Asset::query()->whereNotNull('serial_number')->firstOrFail();
    $inspection = app(InspectionService::class)->create(['asset_id' => $asset->id]);
    $situation = app(StatusBehaviorResolver::class)->definition(
        app(StatusModuleRegistry::class)->entityTypeForRecord($inspection),
        'approved',
    );

    $rows = collect(app(ScreenActionApprovalPreview::class)->rows(
        actionRequest('operation.inspections.update', ['status' => 'approved'], $inspection->id)->toArray(),
        AiAssistantContext::fromArray(['route' => 'operation.inspections.index']),
    ));

    expect($situation?->label)->not->toBeNull()
        ->and($rows->pluck('value'))->toContain($situation->label)
        ->not->toContain('approved');
});

test('o cartão mostra o preço e o total que a tela calcularia, sem o modelo informar preço', function () {
    $fixtures = saleFixtures();
    $request = actionRequest('operation.sales.store', salePayload($fixtures));

    (new ExecuteScreenActionTool(salesContext()))->shouldRequestApproval($request);
    $rows = collect(app(ScreenActionApprovalPreview::class)->rows($request->toArray(), salesContext()));

    expect($rows->firstWhere('label', 'Total')['value'] ?? null)->toBe('R$ 50,00')
        ->and($rows->firstWhere('label', 'Preço')['value'] ?? null)->toBe('Parafuso sextavado IA: 2 × R$ 25,00 = R$ 50,00');
});

test('o cartão mostra cada parte do endereço com o rótulo da tela, não o JSON', function () {
    $branch = Branch::query()->firstOrFail();

    $rows = collect(app(ScreenActionApprovalPreview::class)->rows(
        actionRequest('branches.update', ['address' => ['zip_code' => '18690073', 'city' => 'Itatinga']], $branch->id)->toArray(),
        AiAssistantContext::fromArray(['route' => 'branches.index']),
    ));

    expect($rows->firstWhere('label', 'Cidade')['value'] ?? null)->toBe('Itatinga')
        ->and($rows->pluck('label'))->toContain('CEP')
        ->and($rows->pluck('value')->implode(' '))->not->toContain('{');
});

test('a tela de locações enxerga envio e retorno, que partem de uma locação; a de orçamentos não', function () {
    $catalog = app(ScreenActionCatalog::class);

    expect(array_keys($catalog->forScreen('commercial.rentals.index')))->toContain('operation.shipments.store', 'operation.rental-returns.store')
        ->and(array_keys($catalog->forScreen('commercial.quotations.index')))->not->toContain('operation.shipments.store');
});

test('o copiloto de locações envia a locação pela ação da tela de envios, com o cartão e o mesmo caminho do botão', function () {
    $fixtures = saleFixtures();
    $context = AiAssistantContext::fromArray(['route' => 'commercial.rentals.index']);
    $run = fn (string $action, array $payload, ?string $recordId = null) => app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => actionRequest($action, $payload, $recordId)->toArray(),
    ], $context);
    $rental = $run('commercial.rentals.store', [
        'partner_id' => $fixtures['client']->id,
        'warehouse_id' => $fixtures['warehouse']->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(10)->toDateString(),
        'items' => [['product_id' => $fixtures['product']->id, 'quantity' => 2]],
    ]);
    $run('commercial.rentals.transition', ['status' => 'approved'], $rental['record_id']);
    $request = actionRequest('operation.shipments.store', [
        'commercial_document_id' => $rental['record_id'],
        'warehouse_id' => $fixtures['warehouse']->id,
        'items' => [['product_id' => $fixtures['product']->id, 'quantity' => 2]],
    ]);

    $approval = (new ExecuteScreenActionTool($context))->shouldRequestApproval($request);
    $result = $run('operation.shipments.store', $request['payload']);

    expect($approval)->toBeInstanceOf(Approval::class)
        ->and($result['success'] ?? false)->toBeTrue()
        ->and(CommercialDocument::query()->where('type', CommercialDocumentType::Shipment)->where('origin_document_id', $rental['record_id'])->exists())->toBeTrue();
});

test('cartão de mudança de situação não repete valores que a ação não altera', function () {
    $fixtures = saleFixtures();
    $created = app(ScreenApprovalExecutor::class)->execute([
        'tool' => 'ExecuteScreenActionTool',
        'agent_key' => 'commercial-documents',
        'arguments' => actionRequest('operation.sales.store', salePayload($fixtures))->toArray(),
    ], salesContext());
    $request = actionRequest('operation.sales.transition', ['status' => 'approved'], $created['record_id']);

    (new ExecuteScreenActionTool(salesContext()))->shouldRequestApproval($request);
    $rows = collect(app(ScreenActionApprovalPreview::class)->rows($request->toArray(), salesContext()));

    expect($rows->pluck('label'))->not->toContain('Total')
        ->and($rows->pluck('label'))->not->toContain('Preço');
});
