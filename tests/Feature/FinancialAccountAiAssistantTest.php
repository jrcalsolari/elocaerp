<?php

use App\Ai\Catalog\FinancialAccountAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\FinancialAccounts\CreateFinancialAccountTool;
use App\Ai\Tools\FinancialAccounts\GetFinancialAccountSchemaTool;
use App\Ai\Tools\FinancialAccounts\QueryFinancialAccountsTool;
use App\Models\FinancialAccount;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de contas financeiras usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.financial-accounts.index']);

    expect($context->contextKey())->toBe('financial_accounts')
        ->and($context->isFinancialAccountContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('financial-accounts');
});

test('GetFinancialAccountSchemaTool devolve catálogo', function () {
    $tool = new GetFinancialAccountSchemaTool(app(FinancialAccountAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('financial_accounts')
        ->and($payload['modelo']['campos'])->toHaveKeys(['name', 'type', 'active']);
});

test('CreateFinancialAccountTool persiste conta financeira', function () {
    $name = 'Conta Teste IA '.substr(uniqid(), -6);

    $tool = new CreateFinancialAccountTool;
    $payload = json_decode((string) $tool->handle(new Request([
        'name' => $name,
        'type' => 'bank',
        'bank_code' => '341',
        'agency' => '1234',
        'account_number' => '56789',
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(FinancialAccount::query()->where('name', $name)->exists())->toBeTrue();
});

test('QueryFinancialAccountsTool lista contas financeiras', function () {
    FinancialAccount::query()->firstOrCreate(
        ['name' => 'Caixa matriz'],
        ['type' => 'cash', 'active' => true],
    );

    $tool = new QueryFinancialAccountsTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});
