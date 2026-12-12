<?php

use App\Ai\Agents\FinancialTitleCopilotAgent;
use App\Ai\Catalog\FinancialTitleAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FinancialTitleAgentQuery;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Tools\Cockpit\ListScreenAgentsTool;
use App\Ai\Tools\FinancialTitles\CreateFinancialTitleTool;
use App\Ai\Tools\FinancialTitles\GetFinancialTitleSchemaTool;
use App\Ai\Tools\FinancialTitles\GetFinancialTitleSummaryTool;
use App\Ai\Tools\FinancialTitles\GetFinancialTitleTool;
use App\Ai\Tools\FinancialTitles\QueryFinancialTitlesTool;
use App\Ai\Tools\FinancialTitles\SettleFinancialTitleTool;
use App\Enums\FinancialTitleType;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Services\Ai\AiPendingApprovalService;
use App\Services\Financial\FinancialTitleService;
use App\Services\Financial\FinancialTitleStatusService;
use App\Services\Financial\FinancialTitleSummaryService;
use App\Services\Financial\SettlementService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de contas a receber resolve agente correto', function () {
    $context = AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']);

    expect($context->contextKey())->toBe('financial_titles.receivable')
        ->and($context->screenAgentKey())->toBe('financial-titles-receivable')
        ->and($context->financialTitleDirection())->toBe('receivable');
});

test('contexto de contas a pagar resolve agente correto', function () {
    $context = AiAssistantContext::fromArray(['route' => 'financial.titles.payable']);

    expect($context->screenAgentKey())->toBe('financial-titles-payable')
        ->and($context->financialTitleDirection())->toBe('payable');
});

test('ListScreenAgentsTool inclui agentes financeiros operacionais', function () {
    $tool = app(ListScreenAgentsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);
    $keys = array_column($payload['agents'] ?? [], 'key');

    expect($keys)->toContain('financial-titles-receivable')
        ->and($keys)->toContain('financial-titles-payable')
        ->and($keys)->toContain('financial-settlements')
        ->and($keys)->toContain('financial-cash-flow')
        ->and($keys)->toContain('financial-dre');
});

test('ScreenAgentRegistry resolve agentes financeiros', function () {
    $registry = app(ScreenAgentRegistry::class);

    expect($registry->get('financial-titles-receivable')->key())->toBe('financial-titles-receivable')
        ->and($registry->get('financial-dre')->label())->toBe('DRE');
});

test('GetFinancialTitleSchemaTool devolve catálogo', function () {
    $tool = new GetFinancialTitleSchemaTool(app(FinancialTitleAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('financial_titles');
});

test('QueryFinancialTitlesTool lista títulos a receber', function () {
    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'description' => 'Teste IA título',
        'amount' => 100,
        'due_date' => now()->addDays(3)->toDateString(),
        'status' => app(FinancialTitleStatusService::class)->defaultStatusKey(),
    ]);

    $context = AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']);
    $tool = new QueryFinancialTitlesTool($context, app(FinancialTitleAgentQuery::class));
    $payload = json_decode((string) $tool->handle(new Request(['search' => 'Teste IA'])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});

test('GetFinancialTitleSummaryTool retorna buckets', function () {
    $context = AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']);
    $tool = new GetFinancialTitleSummaryTool(
        $context,
        app(FinancialTitleAgentQuery::class),
        app(FinancialTitleSummaryService::class),
    );
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['summary'])->toHaveKeys(['overdue', 'open', 'total']);
});

test('GetFinancialTitleSummaryTool resume títulos em aberto por cliente', function () {
    $partner = Partner::query()->create([
        'type' => 'pj',
        'name' => 'Cliente Resumo IA',
        'document' => '19093000000191',
        'is_client' => true,
        'status' => 'active',
    ]);
    $status = app(FinancialTitleStatusService::class);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'partner_id' => $partner->id,
        'description' => 'Aberto cliente A',
        'amount' => 100,
        'paid_amount' => 0,
        'due_date' => now()->subDays(5)->toDateString(),
        'status' => $status->defaultStatusKey(),
    ]);
    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'partner_id' => $partner->id,
        'description' => 'Aberto cliente B',
        'amount' => 50,
        'paid_amount' => 0,
        'due_date' => now()->addDays(4)->toDateString(),
        'status' => $status->defaultStatusKey(),
    ]);
    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'partner_id' => $partner->id,
        'description' => 'Já recebido',
        'amount' => 999,
        'paid_amount' => 999,
        'due_date' => now()->subDay()->toDateString(),
        'status' => $status->settledStatusKey(),
    ]);

    $context = AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']);
    $tool = new GetFinancialTitleSummaryTool(
        $context,
        app(FinancialTitleAgentQuery::class),
        app(FinancialTitleSummaryService::class),
    );
    $payload = json_decode((string) $tool->handle(new Request(['include_aging' => true])), true);
    $row = collect($payload['summary']['by_partner'] ?? [])->firstWhere('partner_name', 'Cliente Resumo IA');

    expect($row)->not->toBeNull()
        ->and($row['open_count'])->toBe(2)
        ->and($row['open_total'])->toEqual(150)
        ->and($row['overdue_total'])->toEqual(100);

    $byPartner = json_decode((string) $tool->handle(new Request([
        'by_partner' => true,
        'partner' => 'Cliente Resumo IA',
    ])), true);
    $only = $byPartner['summary']['by_partner'] ?? [];

    expect($only)->toHaveCount(1)
        ->and($only[0]['partner_name'])->toBe('Cliente Resumo IA')
        ->and($only[0]['open_total'])->toEqual(150);
});

test('QueryFinancialTitlesTool filtra cliente e ignora título já baixado', function () {
    $partner = Partner::query()->create([
        'type' => 'pj',
        'name' => 'Cliente Filtro IA',
        'document' => '19093000000272',
        'is_client' => true,
        'status' => 'active',
    ]);
    $status = app(FinancialTitleStatusService::class);

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'partner_id' => $partner->id,
        'description' => 'Aberto filtro IA',
        'amount' => 80,
        'paid_amount' => 30,
        'due_date' => now()->addDays(2)->toDateString(),
        'status' => $status->defaultStatusKey(),
    ]);
    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'partner_id' => $partner->id,
        'description' => 'Baixado filtro IA',
        'amount' => 80,
        'paid_amount' => 80,
        'due_date' => now()->subDay()->toDateString(),
        'status' => $status->settledStatusKey(),
    ]);

    $context = AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']);
    $tool = new QueryFinancialTitlesTool($context, app(FinancialTitleAgentQuery::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'partner' => 'Cliente Filtro IA',
        'open_only' => true,
    ])), true);

    expect($payload['total'])->toBe(1)
        ->and($payload['truncated'])->toBeFalse()
        ->and($payload['items'][0]['description'])->toBe('Aberto filtro IA')
        ->and($payload['items'][0]['remaining_amount'])->toEqual(50)
        ->and($payload['items'][0]['partner_name'])->toBe('Cliente Filtro IA');
});

test('GetFinancialTitleSchemaTool explica roteamento de perguntas', function () {
    $tool = new GetFinancialTitleSchemaTool(app(FinancialTitleAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['roteamento'])->toHaveKey('resumo por cliente / quem deve mais')
        ->and($payload['buckets']['open'])->toBeString();
});

test('CreateFinancialTitleTool valida sem estourar o form request vazio', function () {
    $context = AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']);
    $tool = new CreateFinancialTitleTool($context, app(FinancialTitleService::class));

    $payload = json_decode((string) $tool->handle(new Request([
        'description' => 'Título IA validação',
        'amount' => 25.5,
        'due_date' => now()->addDay()->toDateString(),
    ])), true);

    expect($payload)->toBeArray()
        ->and(array_key_exists('success', $payload) || array_key_exists('error', $payload))->toBeTrue();

    if (($payload['success'] ?? false) === true) {
        $title = FinancialTitle::query()->find($payload['financial_title_id']);

        expect($title)->not->toBeNull()
            ->and($title->type)->toBe(FinancialTitleType::Receivable);
    }
});

test('agente de contas a receber não resolve título a pagar', function () {
    $payable = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Payable,
        'description' => 'Título a pagar isolado',
        'amount' => 80,
        'due_date' => now()->addDays(2)->toDateString(),
        'status' => app(FinancialTitleStatusService::class)->defaultStatusKey(),
    ]);

    $context = AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']);
    $tool = new GetFinancialTitleTool($context);
    $payload = json_decode((string) $tool->handle(new Request([
        'financial_title_id' => $payable->id,
    ])), true);

    expect($payload['error'] ?? null)->toBe('Este título não é de contas a receber.');
});

test('busca por descrição ambígua não escolhe um título qualquer', function () {
    $status = app(FinancialTitleStatusService::class)->defaultStatusKey();

    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'description' => 'Aluguel galpão norte',
        'amount' => 10,
        'due_date' => now()->addDay()->toDateString(),
        'status' => $status,
    ]);
    FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable,
        'description' => 'Aluguel galpão sul',
        'amount' => 20,
        'due_date' => now()->addDays(2)->toDateString(),
        'status' => $status,
    ]);

    $context = AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']);
    $tool = new GetFinancialTitleTool($context);
    $payload = json_decode((string) $tool->handle(new Request([
        'description' => 'Aluguel galpão',
    ])), true);

    expect($payload['error'] ?? null)->toContain('Mais de um título');
});

test('instruções do agente de títulos mencionam schema e confirmação', function () {
    $text = (string) (new FinancialTitleCopilotAgent(
        AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']),
    ))->instructions();

    expect($text)->toContain('GetFinancialTitleSchemaTool')
        ->and($text)->toContain('RN-IA-02');
});

test('baixa pelo copiloto só pede confirmação com título único e mostra cliente, valor e forma de pagamento', function () {
    $status = app(FinancialTitleStatusService::class)->defaultStatusKey();
    $partner = Partner::query()->create(['name' => 'Patricia Gomes', 'is_client' => true]);
    $method = PaymentMethod::query()->create(['name' => 'Transferência', 'type' => 'transfer', 'active' => true]);

    foreach ([4795, 3150] as $amount) {
        $titles[] = FinancialTitle::query()->create([
            'type' => FinancialTitleType::Receivable,
            'description' => 'Faturamento ciclo 1',
            'partner_id' => $partner->id,
            'amount' => $amount,
            'due_date' => now()->subDays(2)->toDateString(),
            'status' => $status,
        ]);
    }

    $tool = new SettleFinancialTitleTool(
        AiAssistantContext::fromArray(['route' => 'financial.titles.receivable']),
        app(SettlementService::class),
    );

    expect($tool->shouldRequestApproval(new Request(['description' => 'Faturamento ciclo 1', 'payment_method_id' => 'transferência'])))->toBeNull()
        ->and($tool->shouldRequestApproval(new Request(['financial_title_id' => $titles[0]->id, 'payment_method_id' => 'pagamento mágico'])))->toBeNull()
        ->and($tool->shouldRequestApproval(new Request(['financial_title_id' => $titles[0]->id, 'payment_method_id' => 'transferência'])))->not->toBeNull()
        ->and(SettleFinancialTitleTool::resolvePaymentMethodId('Transferencia'))->toBe($method->id);

    $preview = collect(app(AiPendingApprovalService::class)->enrichPendingApprovals([
        ['id' => 'b1', 'tool' => 'SettleFinancialTitleTool', 'arguments' => ['financial_title_id' => $titles[0]->id, 'payment_method_id' => 'transferência']],
    ], null)[0]['preview'])->pluck('value', 'label');

    expect($preview['Cliente'])->toBe('Patricia Gomes')
        ->and($preview['Valor da baixa'])->toBe('R$ 4.795,00')
        ->and($preview['Forma de pagamento'])->toBe('Transferência');
});
