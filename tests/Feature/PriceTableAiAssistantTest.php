<?php

use App\Ai\Catalog\PriceTableAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\PriceTablePayloadValidator;
use App\Ai\Tools\PriceTables\CreatePriceTableTool;
use App\Ai\Tools\PriceTables\GetPriceTableSchemaTool;
use App\Ai\Tools\PriceTables\QueryPriceTablesTool;
use App\Models\PriceTable;
use App\Models\Product;
use App\Services\Commercial\PriceTableService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de tabelas de preço usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'commercial.price-tables.index']);

    expect($context->contextKey())->toBe('price_tables')
        ->and($context->isPriceTableContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('price-tables');
});

test('GetPriceTableSchemaTool devolve catálogo', function () {
    $tool = new GetPriceTableSchemaTool(app(PriceTableAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('price_tables')
        ->and($payload['purpose_labels'])->toHaveKeys(['sale', 'rental']);
});

test('CreatePriceTableTool persiste tabela de venda', function () {
    $product = Product::query()->catalogProducts()->first();
    expect($product)->not->toBeNull();

    $tool = new CreatePriceTableTool(
        app(PriceTablePayloadValidator::class),
        app(PriceTableService::class),
    );

    $name = 'Tabela IA '.uniqid();
    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'name' => $name,
            'purpose' => 'sale',
            'items' => [
                ['product_id' => $product->id, 'unit_price' => 150],
            ],
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(PriceTable::query()->where('name', $name)->exists())->toBeTrue();
});

test('QueryPriceTablesTool lista tabelas', function () {
    $tool = new QueryPriceTablesTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKeys(['total', 'price_tables']);
});
