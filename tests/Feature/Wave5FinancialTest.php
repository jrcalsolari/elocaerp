<?php

use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Models\CashFlowEntry;
use App\Models\CommercialDocument;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\FinancialSettlement;
use App\Models\FinancialSettlementReversal;
use App\Models\FinancialTitle;
use App\Models\FinancialTransfer;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('onda 5: usuário autenticado pode listar contas a receber com cards-resumo', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.titles.receivable'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Financial/Titles/Index')
        ->has('summary')
        ->has('valueSummary')
        ->has('valueSummary.columns.amount')
        ->where('direction', 'receivable')
    );
});

test('onda 5: cards-resumo filtram títulos vencidos', function () {
    actingAsTenantUser();

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Vencido teste',
        'amount' => 120,
        'due_date' => now()->subDay()->toDateString(),
    ]);

    $response = $this->get(route('financial.titles.receivable', ['summary_card' => 'overdue']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('filters.summary_card', 'overdue')
        ->has('items.data', 1)
    );
});

test('documentos a receber expõe tendência semanal e aging do cliente', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'type' => 'pj',
        'name' => 'Construtora Horizonte QA',
        'document' => '55443322000181',
        'is_client' => true,
        'status' => 'active',
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'partner_id' => $partner->id,
        'description' => 'Aging QA 10',
        'amount' => 100,
        'paid_amount' => 0,
        'due_date' => now()->subDays(10)->toDateString(),
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'partial',
        'partner_id' => $partner->id,
        'description' => 'Aging QA 45',
        'amount' => 80,
        'paid_amount' => 20,
        'due_date' => now()->subDays(45)->toDateString(),
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'paid',
        'partner_id' => $partner->id,
        'description' => 'Aging QA pago',
        'amount' => 50,
        'paid_amount' => 50,
        'due_date' => now()->subDays(3)->toDateString(),
    ]);

    $response = $this->get(route('financial.titles.receivable', [
        'search' => 'Aging QA',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('summary.trends.overdue.series', 8)
        ->has('summary.trends.open.series', 8)
        ->has('items.data', 3)
        ->where('items.data.0.partner.document', '55.443.322/0001-81')
    );

    $aging = $response->original->getData()['page']['props']['partnerAging'];

    expect(data_get($aging, "{$partner->id}.1_30.total"))->toEqual(100)
        ->and(data_get($aging, "{$partner->id}.1_30.count"))->toBe(1)
        ->and(data_get($aging, "{$partner->id}.31_60.total"))->toEqual(60)
        ->and(data_get($aging, "{$partner->id}.31_60.count"))->toBe(1)
        ->and(data_get($aging, "{$partner->id}.90_plus.total"))->toEqual(0);

    $filtered = $this->get(route('financial.titles.receivable', [
        'search' => 'Aging QA',
        'summary_card' => 'open',
    ]));

    $filtered->assertOk();
    $filtered->assertInertia(fn ($page) => $page
        ->where('filters.summary_card', 'open')
        ->has('items.data', 2)
    );
});

test('documentos a pagar expõe tendência semanal e aging do fornecedor', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'type' => 'pj',
        'name' => 'Fornecedor Horizonte QA',
        'document' => '66778899000155',
        'is_supplier' => true,
        'status' => 'active',
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Payable->value,
        'status' => 'open',
        'partner_id' => $partner->id,
        'description' => 'Aging CP 12',
        'amount' => 200,
        'paid_amount' => 0,
        'due_date' => now()->subDays(12)->toDateString(),
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Payable->value,
        'status' => 'paid',
        'partner_id' => $partner->id,
        'description' => 'Aging CP pago',
        'amount' => 40,
        'paid_amount' => 40,
        'due_date' => now()->subDays(2)->toDateString(),
    ]);

    $response = $this->get(route('financial.titles.payable', [
        'search' => 'Aging CP',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('direction', 'payable')
        ->has('summary.trends.open.series', 8)
        ->has('summary.trends.overdue.series', 8)
        ->has('items.data', 2)
    );

    $aging = $response->original->getData()['page']['props']['partnerAging'];

    expect(data_get($aging, "{$partner->id}.1_30.total"))->toEqual(200)
        ->and(data_get($aging, "{$partner->id}.1_30.count"))->toBe(1);

    $filtered = $this->get(route('financial.titles.payable', [
        'search' => 'Aging CP',
        'summary_card' => 'open',
    ]));

    $filtered->assertOk();
    $filtered->assertInertia(fn ($page) => $page
        ->where('filters.summary_card', 'open')
        ->has('items.data', 1)
    );
});

test('onda 5: filtro TQL por documento origem retorna títulos vinculados', function () {
    actingAsTenantUser();

    $document = CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => 'active',
        'total' => 400,
        'number' => 'LOC-FILTER-TEST',
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Com documento',
        'amount' => 200,
        'due_date' => now()->addDays(5)->toDateString(),
        'commercial_document_id' => $document->id,
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Manual',
        'amount' => 50,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $withDocument = $this->get(route('financial.titles.receivable', [
        'tql' => 'commercial_document ~ "LOC-FILTER"',
    ]));

    $withDocument->assertOk();
    $withDocument->assertInertia(fn ($page) => $page
        ->has('items.data', 1)
        ->where('items.data.0.description', 'Com documento')
    );

    $manualOnly = $this->get(route('financial.titles.receivable', [
        'tql' => 'commercial_document IS EMPTY',
    ]));

    $manualOnly->assertOk();
    $manualOnly->assertInertia(fn ($page) => $page
        ->has('items.data', 1)
        ->where('items.data.0.description', 'Manual')
    );
});

test('onda 5: listagem CR carrega tipo e número do documento origem', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.titles.receivable'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Financial/Titles/Index')
        ->where('direction', 'receivable')
        ->has('settlementFormProps.paymentMethods')
        ->has('items.data')
    );

    $first = collect($response->original->getData()['page']['props']['items']['data'] ?? [])
        ->first(fn ($row) => filled($row['commercial_document']['number'] ?? $row['commercialDocument']['number'] ?? null));

    if ($first) {
        $document = $first['commercial_document'] ?? $first['commercialDocument'] ?? [];
        expect($document['type'] ?? null)->not->toBeEmpty()
            ->and($document['number'] ?? null)->not->toBeEmpty();
    }
});

test('onda 5: schema TQL de contas a receber inclui filtro documento origem', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.titles.receivable'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('fieldLabels.commercial_document', 'Documento origem')
        ->where('tqlSchema.operators.commercial_document', ['=', '!=', '~', '!~', '^', '$', 'IS EMPTY', 'IS NOT EMPTY'])
        ->where('tqlSchema.conditionFields', fn ($fields) => collect($fields)->contains(
            fn ($field) => ($field['key'] ?? null) === 'commercial_document'
                && ($field['type'] ?? null) === 'text',
        ))
    );
});

test('onda 5: usuário autenticado pode atualizar título financeiro aberto', function () {
    actingAsTenantUser();

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Antes',
        'amount' => 100,
        'due_date' => now()->addDays(10)->toDateString(),
    ]);

    $response = $this->put(route('financial.titles.update', $title), [
        'description' => 'Depois',
        'amount' => 150,
        'gross_amount' => 160,
        'interest_amount' => 12.50,
        'discount_amount' => 3.25,
        'withholding_amount' => 1.75,
        'due_date' => now()->addDays(20)->toDateString(),
        'notes' => 'Obs teste',
    ]);

    $response->assertRedirect();
    $title->refresh();
    expect($title->description)->toBe('Depois');
    expect((float) $title->amount)->toBe(150.0);
    expect((float) $title->interest_amount)->toBe(12.50);
    expect((float) $title->discount_amount)->toBe(3.25);
    expect((float) $title->withholding_amount)->toBe(1.75);
    expect($title->notes)->toBe('Obs teste');
});

test('onda 5: usuário autenticado pode estornar recebimentos em lote de título manual', function () {
    actingAsTenantUser();

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Manual para estorno',
        'amount' => 100,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $account = FinancialAccount::query()->first();
    $method = PaymentMethod::query()->first();

    $this->post(route('financial.settlements.store'), [
        'financial_title_id' => $title->id,
        'financial_account_id' => $account?->id,
        'payment_method_id' => $method?->id,
        'amount' => $title->amount,
        'settled_at' => now()->toDateString(),
    ]);

    $title->refresh();

    $response = $this->post(route('financial.settlements.bulk-reverse'), [
        'ids' => [$title->id],
        'reason' => 'Teste estorno lote',
    ]);

    $response->assertRedirect()->assertSessionHas('success', '1 recebimento estornado.');
    expect($title->fresh()->status)->toBe('open');
});

test('onda 5: estorno em lote de dois recebíveis manuais da mesma baixa', function () {
    actingAsTenantUser();

    $account = FinancialAccount::query()->first();
    $method = PaymentMethod::query()->first();

    $first = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Audit R87a CR lote',
        'amount' => 100,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $second = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Audit R87b CR lote',
        'amount' => 100,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $this->post(route('financial.settlements.bulk-store'), [
        'ids' => [$first->id, $second->id],
        'financial_account_id' => $account?->id,
        'payment_method_id' => $method?->id,
        'settled_at' => now()->toDateString(),
    ])->assertRedirect()->assertSessionHas('success');

    expect($first->fresh()->status)->toBe('paid')
        ->and($second->fresh()->status)->toBe('paid');

    $response = $this->post(route('financial.settlements.bulk-reverse'), [
        'ids' => [$first->id, $second->id],
        'reason' => 'Teste estorno lote mesma baixa',
    ]);

    $response->assertRedirect()->assertSessionHas('success', '2 recebimentos estornados.');
    expect($first->fresh()->status)->toBe('open')
        ->and($second->fresh()->status)->toBe('open');
});

test('onda 5: estorno em lote de contas a pagar retorna toast de pagamentos', function () {
    actingAsTenantUser();

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Payable->value,
        'status' => 'open',
        'description' => 'Manual CP para estorno',
        'amount' => 80,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $account = FinancialAccount::query()->first();
    $method = PaymentMethod::query()->first();

    $this->post(route('financial.settlements.store'), [
        'financial_title_id' => $title->id,
        'financial_account_id' => $account?->id,
        'payment_method_id' => $method?->id,
        'amount' => $title->amount,
        'settled_at' => now()->toDateString(),
    ]);

    $title->refresh();

    $response = $this->post(route('financial.settlements.bulk-reverse'), [
        'ids' => [$title->id],
        'reason' => 'Teste estorno CP',
    ]);

    $response->assertRedirect()->assertSessionHas('success', '1 pagamento estornado.');
    expect($title->fresh()->status)->toBe('open');
});

// QA2-FIN-006 (RN-FIN-03/04): o estorno da baixa é permitido, com motivo, também em título de documento de origem.
test('onda 5: usuário autenticado estorna em lote a baixa de título com documento de origem', function () {
    actingAsTenantUser();

    $document = CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => 'active',
        'total' => 400,
    ]);

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'paid',
        'description' => 'Locação vinculada',
        'amount' => 400,
        'paid_amount' => 400,
        'due_date' => now()->addDays(5)->toDateString(),
        'commercial_document_id' => $document->id,
    ]);

    FinancialSettlement::query()->create([
        'financial_title_id' => $title->id,
        'amount' => 400,
        'settled_at' => now(),
    ]);

    $response = $this->post(route('financial.settlements.bulk-reverse'), [
        'ids' => [$title->id],
        'reason' => 'Boleto devolvido',
    ]);

    $response->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', '1 recebimento estornado.');
    expect($title->fresh()->status)->toBe('open');
});

test('onda 5: cards-resumo recalculam com filtro de período', function () {
    actingAsTenantUser();

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Dentro do mês',
        'amount' => 300,
        'due_date' => now()->startOfMonth()->addDays(5)->toDateString(),
    ]);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Próximo mês',
        'amount' => 500,
        'due_date' => now()->addMonth()->startOfMonth()->addDays(3)->toDateString(),
    ]);

    $response = $this->get(route('financial.titles.receivable', [
        'period' => 'this_month',
        'search' => 'Dentro do mês',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('filters.period', 'this_month')
        ->where('summary.total.total', fn ($total) => (float) $total === 300.0)
        ->has('items.data', 1)
    );
});

test('onda 5: usuário autenticado pode listar títulos financeiros', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.titles.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Financial/Titles/Index'));
});

test('onda 5: usuário autenticado pode criar título financeiro', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.titles.create'));

    $response->assertRedirect(route('financial.titles.index'))
        ->assertSessionHas('workspace_modal', ['type' => 'create', 'recordId' => null, 'data' => []]);
});

test('onda 5: usuário autenticado pode salvar título financeiro', function () {
    actingAsTenantUser();

    $countBefore = FinancialTitle::query()->count();

    $response = $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Receivable->value,
        'description' => 'Título teste',
        'amount' => 500.00,
        'due_date' => now()->addDays(15)->toDateString(),
    ]);

    $response->assertRedirect(route('financial.titles.index'));
    $response->assertSessionHas('success', 'Título financeiro criado.');
    expect(FinancialTitle::query()->count())->toBe($countBefore + 1);
});

test('onda 5: create de título persiste juros desconto e retenção', function () {
    actingAsTenantUser();

    $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Receivable->value,
        'description' => 'Título com encargos',
        'amount' => 250.00,
        'gross_amount' => 260.00,
        'interest_amount' => 15.50,
        'discount_amount' => 5.00,
        'withholding_amount' => 2.25,
        'due_date' => now()->addDays(10)->toDateString(),
    ])->assertRedirect(route('financial.titles.index'))
        ->assertSessionHas('success', 'Título financeiro criado.');

    $title = FinancialTitle::query()->where('description', 'Título com encargos')->first();

    expect($title)->not->toBeNull()
        ->and((float) $title->amount)->toBe(250.00)
        ->and((float) $title->gross_amount)->toBe(260.00)
        ->and((float) $title->interest_amount)->toBe(15.50)
        ->and((float) $title->discount_amount)->toBe(5.00)
        ->and((float) $title->withholding_amount)->toBe(2.25);
});

test('onda 5: usuário autenticado pode listar baixas', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.settlements.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Financial/Settlements/Index')
        ->has('openTitles')
    );
});

test('baixas expõem cards de resumo e filtram recebimentos', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'type' => 'pj',
        'name' => 'Parceiro Baixa QA',
        'document' => '11223344000166',
        'is_client' => true,
        'is_supplier' => true,
        'status' => 'active',
    ]);

    $receivable = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'paid',
        'partner_id' => $partner->id,
        'description' => 'Título baixa QA receber',
        'amount' => 150,
        'paid_amount' => 150,
        'due_date' => now()->toDateString(),
    ]);

    $payable = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Payable->value,
        'status' => 'paid',
        'partner_id' => $partner->id,
        'description' => 'Título baixa QA pagar',
        'amount' => 80,
        'paid_amount' => 80,
        'due_date' => now()->toDateString(),
    ]);

    $reversedTitle = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'partner_id' => $partner->id,
        'description' => 'Título baixa QA estorno',
        'amount' => 40,
        'paid_amount' => 0,
        'due_date' => now()->toDateString(),
    ]);

    FinancialSettlement::query()->create([
        'financial_title_id' => $receivable->id,
        'amount' => 150,
        'settled_at' => now()->toDateString(),
        'notes' => 'Baixa QA rec',
    ]);

    FinancialSettlement::query()->create([
        'financial_title_id' => $payable->id,
        'amount' => 80,
        'settled_at' => now()->toDateString(),
        'notes' => 'Baixa QA pay',
    ]);

    $reversed = FinancialSettlement::query()->create([
        'financial_title_id' => $reversedTitle->id,
        'amount' => 40,
        'settled_at' => now()->toDateString(),
        'notes' => 'Baixa QA estorno',
    ]);

    FinancialSettlementReversal::query()->create([
        'financial_settlement_id' => $reversed->id,
        'reason' => 'Estorno do teste de baixas',
        'reversed_at' => now(),
    ]);

    $response = $this->get(route('financial.settlements.index', [
        'search' => 'Baixa QA',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('summary.trends.total.series', 8)
        ->has('summary.trends.receivable.series', 8)
        ->where('summary.total.count', 2)
        ->where('summary.receivable.count', 1)
        ->where('summary.payable.count', 1)
        ->where('summary.reversed.count', 1)
        ->has('items.data', 3)
        ->where('items.data.0.title.partner.name', 'Parceiro Baixa QA')
    );

    $props = $response->original->getData()['page']['props'];

    expect(data_get($props, 'summary.total.total'))->toEqual(230)
        ->and(data_get($props, 'summary.receivable.total'))->toEqual(150)
        ->and(data_get($props, 'summary.reversed.total'))->toEqual(40);

    $this->get(route('financial.settlements.index', [
        'search' => 'Baixa QA',
        'summary_card' => 'receivable',
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.summary_card', 'receivable')
        ->has('items.data', 1)
        ->where('items.data.0.notes', 'Baixa QA rec')
    );
});

test('onda 5: usuário autenticado pode registrar baixa', function () {
    actingAsTenantUser();

    $title = FinancialTitle::query()->where('status', 'open')->first();
    expect($title)->not->toBeNull();

    $account = FinancialAccount::query()->first();
    $method = PaymentMethod::query()->first();

    $response = $this->post(route('financial.settlements.store'), [
        'financial_title_id' => $title->id,
        'financial_account_id' => $account?->id,
        'payment_method_id' => $method?->id,
        'amount' => 100.00,
        'settled_at' => now()->toDateString(),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success', 'Baixa registrada.');
    expect(FinancialSettlement::query()->where('financial_title_id', $title->id)->exists())->toBeTrue();
});

test('onda 5: usuário autenticado pode listar fluxo de caixa', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.cash-flow.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Financial/CashFlow/Index')
        ->has('viewModes')
        ->where('currentView', 'consolidado')
    );
});

test('onda 5: fluxo de caixa aceita visão provisionado via query param', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.cash-flow.index', ['view' => 'provisionado']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('currentView', 'provisionado')
        ->where('dashboard.filters.scenario', 'projetado')
    );
});

test('onda 5: fluxo de caixa calcula saldo, projeção e movimentações do mês', function () {
    actingAsTenantUser();

    $center = CostCenter::query()->create([
        'code' => 'CF-PAINEL',
        'name' => 'Centro fluxo painel',
        'active' => true,
    ]);

    CashFlowEntry::query()->create([
        'cost_center_id' => $center->id,
        'type' => 'in',
        'amount' => 1000,
        'entry_date' => '2035-05-15',
        'description' => 'Saldo anterior painel',
    ]);
    CashFlowEntry::query()->create([
        'cost_center_id' => $center->id,
        'type' => 'in',
        'amount' => 400,
        'entry_date' => '2035-06-10',
        'description' => 'Recebimento painel',
    ]);
    CashFlowEntry::query()->create([
        'cost_center_id' => $center->id,
        'type' => 'out',
        'amount' => 150,
        'entry_date' => '2035-06-20',
        'description' => 'Pagamento painel',
    ]);
    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'cost_center_id' => $center->id,
        'description' => 'Previsto painel',
        'amount' => 80,
        'due_date' => now()->addDays(10)->toDateString(),
    ]);
    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'cost_center_id' => $center->id,
        'description' => 'Previsto no mês',
        'amount' => 50,
        'due_date' => '2035-06-15',
    ]);

    $filters = [
        'month' => '2035-06',
        'cost_center_id' => $center->id,
        'scenario' => 'realizado',
    ];

    $response = $this->get(route('financial.cash-flow.index', $filters));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Financial/CashFlow/Index')
        ->where('dashboard.filters.month', '2035-06')
        ->where('dashboard.filters.scenario', 'realizado')
        ->where('dashboard.kpis.opening.value', fn ($value) => (float) $value === 1000.0)
        ->where('dashboard.kpis.inflow.value', fn ($value) => (float) $value === 400.0)
        ->where('dashboard.kpis.outflow.value', fn ($value) => (float) $value === 150.0)
        ->where('dashboard.kpis.closing.value', fn ($value) => (float) $value === 1250.0)
        ->where('dashboard.kpis.projected.value', fn ($value) => (float) $value === 80.0)
        ->where('dashboard.kpis.upcoming_count.value', 1)
        ->where('dashboard.upcoming.0.title', 'Previsto painel')
        ->where('dashboard.movements.rows.0.description', 'Pagamento painel')
        ->where('dashboard.movements.rows.0.balance', fn ($value) => (float) $value === 1250.0)
        ->has('dashboard.daily.balance')
        ->has('dashboard.weekly.categories')
        ->has('dashboard.projection.balance')
        ->has('dashboard.insights.risk')
    );

    $projected = $this->get(route('financial.cash-flow.index', [
        ...$filters,
        'scenario' => 'projetado',
    ]));

    $projected->assertOk();
    $projected->assertInertia(fn ($page) => $page
        ->where('dashboard.kpis.inflow.value', fn ($value) => (float) $value === 450.0)
        ->where('dashboard.kpis.closing.value', fn ($value) => (float) $value === 1300.0)
    );
});

test('onda 5: rota legada de relatórios financeiros redireciona ao hub', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.reports.index'));

    $response->assertRedirect(route('platform.report-hub.index', ['hub' => 'financeiro']));
});

test('onda 5: dre abre o painel do mês atual', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.reports.dre'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Financial/Dre/Index')
        ->where('dashboard.month', now()->format('Y-m'))
        ->where('dashboard.compare', 'previous_month')
        ->has('dashboard.kpis', 7)
        ->has('dashboard.statement')
        ->has('dashboard.trend.categories', 12)
        ->has('dashboard.waterfall')
        ->has('dashboard.insights')
    );
});

test('onda 5: dre respeita mês e comparação informados', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.reports.dre', [
        'month' => '2026-01',
        'compare' => 'previous_year',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Financial/Dre/Index')
        ->where('dashboard.month', '2026-01')
        ->where('dashboard.compare', 'previous_year')
    );
});

test('onda 5: usuário autenticado pode acessar plano de contas', function () {
    actingAsTenantUser();

    $response = $this->get(route('settings.chart-of-accounts.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Settings/ChartOfAccounts/Index'));
});

test('onda 5: usuário autenticado pode acessar formas de pagamento', function () {
    actingAsTenantUser();

    $response = $this->get(route('settings.payment-methods.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Settings/PaymentMethods/Index'));
});

test('onda 5: usuário autenticado pode acessar contas financeiras', function () {
    actingAsTenantUser();

    $response = $this->get(route('settings.financial-accounts.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Settings/FinancialAccounts/Index'));
});

test('onda 5: pode imprimir fatura e recibo de título financeiro com baixas', function () {
    actingAsTenantUser();

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Fatura teste',
        'amount' => 320,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $this->get(route('financial.titles.invoice', $title))
        ->assertOk()
        ->assertSee('FATURA')
        ->assertSee('Fatura teste');

    $this->get(route('financial.titles.receipt.print', $title))
        ->assertNotFound();

    $account = FinancialAccount::query()->firstOrCreate(
        ['name' => 'Conta Corrente Principal'],
        ['type' => 'bank', 'balance' => 10000, 'active' => true]
    );
    $method = PaymentMethod::query()->first();

    $this->post(route('financial.settlements.store'), [
        'financial_title_id' => $title->id,
        'financial_account_id' => $account->id,
        'payment_method_id' => $method?->id,
        'amount' => 120,
        'settled_at' => now()->subDays(2)->toDateString(),
    ])->assertRedirect();

    $this->post(route('financial.settlements.store'), [
        'financial_title_id' => $title->id,
        'financial_account_id' => $account->id,
        'payment_method_id' => $method?->id,
        'amount' => 100,
        'settled_at' => now()->toDateString(),
    ])->assertRedirect();

    $this->get(route('financial.titles.receipt.print', $title))
        ->assertOk()
        ->assertSee('RECIBO DE PAGAMENTO')
        ->assertSee('Baixas registradas')
        ->assertSee('R$ 220,00')
        ->assertSee('Saldo em aberto');
});

test('onda 5: pode agrupar títulos em aberto do mesmo parceiro', function () {
    actingAsTenantUser();

    $partner = Partner::query()->first();
    expect($partner)->not->toBeNull();

    $first = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'partner_id' => $partner->id,
        'description' => 'Parcela 1',
        'amount' => 100,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $second = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'partner_id' => $partner->id,
        'description' => 'Parcela 2',
        'amount' => 200,
        'due_date' => now()->addDays(10)->toDateString(),
    ]);

    $response = $this->post(route('financial.titles.bulk-group'), [
        'ids' => [$first->id, $second->id],
    ]);

    $response->assertRedirect();
    $first->refresh();
    $second->refresh();
    expect($first->status)->toBe('cancelled');
    expect($second->status)->toBe('cancelled');

    $grouped = FinancialTitle::query()
        ->where('status', 'open')
        ->where('description', 'like', 'Agrupamento%')
        ->first();

    expect($grouped)->not->toBeNull();
    expect((float) $grouped->amount)->toBe(300.0);
});

test('onda 5: pode registrar transferência entre contas financeiras', function () {
    actingAsTenantUser();

    $from = FinancialAccount::query()->firstOrCreate(
        ['name' => 'Conta Corrente Principal'],
        ['type' => 'bank', 'balance' => 10000, 'active' => true]
    );
    $to = FinancialAccount::query()->firstOrCreate(
        ['name' => 'Conta Poupança Teste'],
        ['type' => 'bank', 'balance' => 5000, 'active' => true]
    );
    $accounts = collect([$from, $to]);

    $response = $this->post(route('financial.transfers.store'), [
        'from_account_id' => $accounts[0]->id,
        'to_account_id' => $accounts[1]->id,
        'amount' => 150,
        'transfer_date' => now()->toDateString(),
        'description' => 'Transferência teste',
    ]);

    $response->assertRedirect();
    expect(FinancialTransfer::query()->count())->toBe(1);
    expect(CashFlowEntry::query()->where('reference_type', FinancialTransfer::class)->count())->toBe(2);
});

test('onda 5: situações financeiras configuráveis alimentam catálogo e confirmar lançamento', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.titles.receivable'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('statusCatalog.labels.open')
        ->where('statusCatalog.labels.paid', 'Confirmado')
        ->where('statusCatalog.settledKeys.0', 'paid')
    );

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Status catalog teste',
        'amount' => 80,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $account = FinancialAccount::query()->firstOrCreate(
        ['name' => 'Conta Corrente Principal'],
        ['type' => 'bank', 'balance' => 10000, 'active' => true]
    );
    $method = PaymentMethod::query()->first();

    $this->post(route('financial.settlements.store'), [
        'financial_title_id' => $title->id,
        'financial_account_id' => $account->id,
        'payment_method_id' => $method?->id,
        'amount' => 80,
        'settled_at' => now()->toDateString(),
    ])->assertRedirect();

    expect($title->fresh()->status)->toBe('paid');
});

test('onda 5: overlay de detalhe do título inclui composição, fiscal e dados do parceiro', function () {
    actingAsTenantUser();

    $partner = Partner::query()->create([
        'type' => 'pj',
        'name' => 'Cliente Detalhe',
        'email' => 'cliente.detalhe@example.test',
        'phone' => '11999990000',
        'is_client' => true,
    ]);

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Título detalhe overlay',
        'amount' => 750,
        'due_date' => now()->addDays(7)->toDateString(),
        'partner_id' => $partner->id,
    ]);

    $nfse = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfse,
        'status' => 'authorized',
        'number' => 'NFSE-SHOW',
        'total' => 750,
        'authorized_at' => now(),
    ]);

    $title->update(['fiscal_document_id' => $nfse->id]);

    $this->get(route('financial.titles.receivable', [
        '_modal' => 'show-title',
        '_record' => $title->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Financial/Titles/Index')
            ->where('modalProps.title.id', $title->id)
            ->where('modalProps.title.description', 'Título detalhe overlay')
            ->where('modalProps.title.partner.name', 'Cliente Detalhe')
            ->where('modalProps.title.partner.email', 'cliente.detalhe@example.test')
            ->where('modalProps.title.authorized_fiscal_documents.0.id', $nfse->id)
            ->where('modalProps.title.authorized_fiscal_documents.0.type', 'nfse')
            ->has('modalProps.customFieldDefinitions')
        );
});

test('onda 5: contas a receber expõem documentos fiscais autorizados para impressão', function () {
    actingAsTenantUser();

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Com NFS-e autorizada',
        'amount' => 500,
        'due_date' => now()->addDays(10)->toDateString(),
    ]);

    $nfse = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfse,
        'status' => 'authorized',
        'number' => 'NFSE-001',
        'total' => 500,
        'authorized_at' => now(),
    ]);

    $title->update(['fiscal_document_id' => $nfse->id]);

    $this->get(route('financial.titles.receivable'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items.data')
            ->where('items.data', fn ($items) => collect($items)->contains(
                fn ($row) => ($row['description'] ?? null) === 'Com NFS-e autorizada'
                    && ($row['authorized_fiscal_documents'][0]['id'] ?? null) === $nfse->id
                    && ($row['authorized_fiscal_documents'][0]['type'] ?? null) === 'nfse'
            ))
        );
});

test('onda 5: impressão de documento fiscal autorizado vinculado ao título', function () {
    actingAsTenantUser();

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Impressão NFS-e',
        'amount' => 300,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $nfse = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfse,
        'status' => 'authorized',
        'number' => 'NFSE-PRINT',
        'total' => 300,
        'authorized_at' => now(),
    ]);

    $title->update(['fiscal_document_id' => $nfse->id]);

    $this->get(route('fiscal.documents.print', $nfse))
        ->assertOk()
        ->assertSee('NFSE-PRINT')
        ->assertSee('NFS-e');
});

test('onda 5: documento fiscal não autorizado não pode ser impresso', function () {
    actingAsTenantUser();

    $document = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfse,
        'status' => 'draft',
        'total' => 100,
    ]);

    $this->get(route('fiscal.documents.print', $document))->assertNotFound();
});

test('onda 5: listagens financeiras serializam due_date e settled_at como data de calendário', function () {
    actingAsTenantUser();

    $dueDate = '2026-09-21';
    $settledAt = '2026-09-06';

    $receivable = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Vencimento calendário CR',
        'amount' => 210,
        'due_date' => $dueDate,
    ]);

    $payable = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Payable->value,
        'status' => 'paid',
        'description' => 'Baixa calendário CP',
        'amount' => 90,
        'paid_amount' => 90,
        'due_date' => $dueDate,
    ]);

    FinancialSettlement::query()->create([
        'financial_title_id' => $payable->id,
        'amount' => 90,
        'settled_at' => $settledAt,
    ]);

    $this->get(route('financial.titles.receivable'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('direction', 'receivable')
            ->where('items.data', fn ($items) => collect($items)->contains(
                fn ($row) => ($row['id'] ?? null) === $receivable->id
                    && ($row['due_date'] ?? null) === $dueDate
            ))
        );

    $this->get(route('financial.titles.payable'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('direction', 'payable')
            ->where('items.data', fn ($items) => collect($items)->contains(
                fn ($row) => ($row['id'] ?? null) === $payable->id
                    && ($row['due_date'] ?? null) === $dueDate
            ))
        );

    $this->get(route('financial.titles.payable', ['view' => 'kanban']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('kanban.columns')
            ->where('kanban.columns', fn ($columns) => collect($columns)->contains(
                fn ($column) => collect($column['items'] ?? [])->contains(
                    fn ($row) => ($row['id'] ?? null) === $payable->id
                        && ($row['due_date'] ?? null) === $dueDate
                )
            ))
        );

    $this->get(route('financial.settlements.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('items.data', fn ($items) => collect($items)->contains(
                fn ($row) => ($row['financial_title_id'] ?? null) === $payable->id
                    && ($row['settled_at'] ?? null) === $settledAt
            ))
        );
});

test('onda 5: estorno em lote aceita motivo omitido', function () {
    actingAsTenantUser();

    $title = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Estorno sem motivo',
        'amount' => 100,
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    $account = FinancialAccount::query()->first();
    $method = PaymentMethod::query()->first();

    $this->post(route('financial.settlements.store'), [
        'financial_title_id' => $title->id,
        'financial_account_id' => $account?->id,
        'payment_method_id' => $method?->id,
        'amount' => $title->amount,
        'settled_at' => now()->toDateString(),
    ])->assertRedirect();

    $this->post(route('financial.settlements.bulk-reverse'), [
        'ids' => [$title->id],
    ])->assertRedirect();

    expect($title->fresh()->status)->toBe('open');
});
