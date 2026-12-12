<?php

use App\Ai\Catalog\CostCenterAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\CostCenters\CreateCostCenterTool;
use App\Ai\Tools\CostCenters\GetCostCenterSchemaTool;
use App\Ai\Tools\CostCenters\QueryCostCentersTool;
use App\Models\CostCenter;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de centros de custo usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);

    expect($context->contextKey())->toBe('cost_centers')
        ->and($context->isCostCenterContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('cost-centers');
});

test('GetCostCenterSchemaTool devolve catálogo', function () {
    $tool = new GetCostCenterSchemaTool(app(CostCenterAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('cost_centers')
        ->and($payload['modelo']['campos'])->toHaveKeys(['code', 'name', 'active']);
});

test('CreateCostCenterTool persiste centro de custo', function () {
    $code = 'T'.strtoupper(substr(uniqid(), -4));

    $tool = new CreateCostCenterTool;
    $payload = json_decode((string) $tool->handle(new Request([
        'code' => $code,
        'name' => 'Centro Teste IA',
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(CostCenter::query()->where('code', $code)->exists())->toBeTrue();
});

test('QueryCostCentersTool lista centros de custo', function () {
    CostCenter::query()->firstOrCreate(['code' => 'ADM'], ['name' => 'Administrativo', 'active' => true]);

    $tool = new QueryCostCentersTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});
