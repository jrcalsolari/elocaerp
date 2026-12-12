<?php

use App\Ai\Agents\ProductCopilotAgent;
use App\Ai\Catalog\ProductAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ProductLookupResolver;
use App\Ai\Support\ProductPayloadValidator;
use App\Ai\Tools\Cockpit\ListScreenAgentsTool;
use App\Ai\Tools\Products\CreateProductTool;
use App\Ai\Tools\Products\GetProductSchemaTool;
use App\Ai\Tools\Products\LookupProductsTool;
use App\Models\Product;
use App\Services\Product\ProductService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de produtos usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'products.index']);

    expect($context->contextKey())->toBe('products')
        ->and($context->isProductContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('products');
});

test('ListScreenAgentsTool inclui agente de produtos', function () {
    $tool = app(ListScreenAgentsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect(collect($payload['agents'])->pluck('key'))->toContain('products', 'product-units', 'price-tables', 'branches', 'warehouses');
});

test('GetProductSchemaTool devolve catálogo operacional', function () {
    $tool = new GetProductSchemaTool(app(ProductAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKeys(['domain', 'modelo', 'lookups', 'tools'])
        ->and($payload['domain'])->toBe('products');
});

test('LookupProductsTool encontra produto por SKU', function () {
    $product = Product::query()->catalogProducts()->first();

    expect($product)->not->toBeNull();

    $tool = new LookupProductsTool;
    $payload = json_decode((string) $tool->handle(new Request(['search' => $product->sku])), true);

    expect($payload['count'])->toBeGreaterThanOrEqual(1)
        ->and(collect($payload['products'])->pluck('id'))->toContain($product->id);
});

test('CreateProductTool persiste produto válido', function () {
    $tool = new CreateProductTool(
        app(ProductPayloadValidator::class),
        app(ProductLookupResolver::class),
        app(ProductService::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'name' => 'Produto IA Teste',
            'sku' => 'IA-TEST-'.uniqid(),
            'control_mode' => 'quantity_tracked',
            'unit' => 'UN',
            'sale_price' => 99.9,
            'sale_enabled' => true,
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and($payload['ui_actions'] ?? [])->not->toBeEmpty()
        ->and(Product::query()->find($payload['product_id']))->not->toBeNull();
});

test('instruções do agente de produtos mencionam schema e confirmação', function () {
    $text = (string) (new ProductCopilotAgent(
        AiAssistantContext::fromArray(['route' => 'products.index']),
    ))->instructions();

    expect($text)->toContain('GetProductSchemaTool')
        ->and($text)->toContain('RN-IA-02');
});
