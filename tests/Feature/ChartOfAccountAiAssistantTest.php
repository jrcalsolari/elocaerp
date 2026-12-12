<?php

use App\Ai\Catalog\ChartOfAccountAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\ChartOfAccounts\CreateChartOfAccountTool;
use App\Ai\Tools\ChartOfAccounts\GetChartOfAccountSchemaTool;
use App\Ai\Tools\ChartOfAccounts\QueryChartOfAccountsTool;
use App\Models\ChartOfAccount;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de plano de contas usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.chart-of-accounts.index']);

    expect($context->contextKey())->toBe('chart_of_accounts')
        ->and($context->isChartOfAccountContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('chart-of-accounts');
});

test('GetChartOfAccountSchemaTool devolve catálogo', function () {
    $tool = new GetChartOfAccountSchemaTool(app(ChartOfAccountAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('chart_of_accounts')
        ->and($payload['modelo']['campos'])->toHaveKeys(['code', 'name', 'type', 'active']);
});

test('CreateChartOfAccountTool persiste conta contábil', function () {
    $code = 'T'.substr(uniqid(), -4);

    $tool = new CreateChartOfAccountTool;
    $payload = json_decode((string) $tool->handle(new Request([
        'code' => $code,
        'name' => 'Receita Teste IA',
        'type' => 'revenue',
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(ChartOfAccount::query()->where('code', $code)->exists())->toBeTrue();
});

test('QueryChartOfAccountsTool lista contas', function () {
    ChartOfAccount::query()->firstOrCreate(
        ['code' => '3.1'],
        ['name' => 'Receita locação', 'type' => 'revenue', 'active' => true],
    );

    $tool = new QueryChartOfAccountsTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});
