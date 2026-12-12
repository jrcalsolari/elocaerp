<?php

use App\Ai\Catalog\ProductUnitAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\ProductUnits\CreateProductUnitTool;
use App\Ai\Tools\ProductUnits\GetProductUnitSchemaTool;
use App\Ai\Tools\ProductUnits\QueryProductUnitsTool;
use App\Models\ProductUnit;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de unidades usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.product-units.index']);

    expect($context->contextKey())->toBe('product_units')
        ->and($context->isProductUnitContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('product-units');
});

test('GetProductUnitSchemaTool devolve catálogo', function () {
    $tool = new GetProductUnitSchemaTool(app(ProductUnitAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('product_units')
        ->and($payload['modelo']['campos'])->toHaveKeys(['code', 'name', 'active']);
});

test('CreateProductUnitTool persiste unidade', function () {
    $code = 'T'.strtoupper(substr(uniqid(), -4));

    $tool = new CreateProductUnitTool;
    $payload = json_decode((string) $tool->handle(new Request([
        'code' => $code,
        'name' => 'Unidade Teste IA',
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(ProductUnit::query()->where('code', $code)->exists())->toBeTrue();
});

test('QueryProductUnitsTool lista unidades', function () {
    ProductUnit::query()->firstOrCreate(['code' => 'UN'], ['name' => 'Unidade', 'active' => true]);

    $tool = new QueryProductUnitsTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});
