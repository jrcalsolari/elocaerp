<?php

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\QueryProductsTool;
use App\Enums\ControlMode;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('QueryProductsTool conta só mercadorias por padrão', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        Product::query()->create([
            'sku' => 'QA-MERCH-'.uniqid(),
            'name' => 'Mercadoria QA',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'is_service' => false,
            'status' => 'active',
        ]);

        Product::query()->create([
            'sku' => 'QA-SVC-'.uniqid(),
            'name' => 'Serviço QA',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'is_service' => true,
            'status' => 'active',
        ]);

        $tool = new QueryProductsTool(new AiAssistantContext(route: 'ai.chat'));

        return json_decode((string) $tool->handle(new Request([])), true);
    });

    expect($payload['total'])->toBeGreaterThanOrEqual(1)
        ->and(collect($payload['products'])->every(fn ($row) => $row['is_service'] === false))->toBeTrue();
});

test('QueryProductsTool service_only lista serviços', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        Product::query()->create([
            'sku' => 'QA-SVC2-'.uniqid(),
            'name' => 'Serviço QA 2',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'is_service' => true,
            'status' => 'active',
        ]);

        $tool = new QueryProductsTool(new AiAssistantContext(route: 'ai.chat'));

        return json_decode((string) $tool->handle(new Request(['service_only' => true])), true);
    });

    expect($payload['total'])->toBeGreaterThanOrEqual(1)
        ->and(collect($payload['products'])->every(fn ($row) => $row['is_service'] === true))->toBeTrue();
});

test('QueryProductsTool declara include_services no schema', function () {
    $tool = new QueryProductsTool(new AiAssistantContext(route: 'ai.chat'));
    $schema = $tool->schema(new JsonSchemaTypeFactory);

    expect($schema)->toHaveKey('include_services');
});
