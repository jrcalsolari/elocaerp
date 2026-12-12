<?php

use App\Ai\Catalog\PdvRegisterAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\PdvRegisters\GetPdvRegisterSchemaTool;
use App\Ai\Tools\PdvRegisters\QueryPdvRegistersTool;
use App\Models\Branch;
use App\Models\FinancialAccount;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de caixas PDV resolve agente', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.pdv-registers.index']);

    expect($context->isPdvRegisterContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('pdv-registers');
});

test('GetPdvRegisterSchemaTool devolve catálogo', function () {
    $tool = new GetPdvRegisterSchemaTool(app(PdvRegisterAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('pdv_registers');
});

test('QueryPdvRegistersTool lista caixas', function () {
    $branch = Branch::query()->where('active', true)->first();
    $account = FinancialAccount::query()->where('type', 'cash')->where('active', true)->first();

    expect($branch)->not->toBeNull()
        ->and($account)->not->toBeNull();

    $tool = new QueryPdvRegistersTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKey('registers');
});
