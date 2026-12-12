<?php

use App\Ai\Agents\WarehouseCopilotAgent;
use App\Ai\Catalog\WarehouseAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\WarehouseLookupResolver;
use App\Ai\Support\WarehousePayloadValidator;
use App\Ai\Tools\Warehouses\CreateWarehouseTool;
use App\Ai\Tools\Warehouses\GetWarehouseSchemaTool;
use App\Ai\Tools\Warehouses\LookupWarehousesTool;
use App\Models\Branch;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de depósitos usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.warehouses.index']);

    expect($context->contextKey())->toBe('warehouses')
        ->and($context->isWarehouseContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('warehouses');
});

test('GetWarehouseSchemaTool devolve catálogo operacional', function () {
    $tool = new GetWarehouseSchemaTool(app(WarehouseAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKeys(['domain', 'modelo', 'tools'])
        ->and($payload['domain'])->toBe('warehouses');
});

test('LookupWarehousesTool encontra depósito por código', function () {
    $warehouse = Warehouse::query()->first();

    expect($warehouse)->not->toBeNull();

    $tool = new LookupWarehousesTool;
    $payload = json_decode((string) $tool->handle(new Request(['search' => $warehouse->code])), true);

    expect($payload['count'])->toBeGreaterThanOrEqual(1)
        ->and(collect($payload['warehouses'])->pluck('id'))->toContain($warehouse->id);
});

test('CreateWarehouseTool persiste depósito com filial inferida', function () {
    Branch::query()->where('active', true)->update(['active' => false]);
    $branch = Branch::query()->first();
    $branch?->update(['active' => true]);

    expect($branch)->not->toBeNull();

    $code = 'IA'.strtoupper(substr(uniqid(), -4));

    $tool = new CreateWarehouseTool(
        app(WarehousePayloadValidator::class),
        app(WarehouseLookupResolver::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'code' => $code,
            'name' => 'Depósito IA Teste',
            'active' => true,
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and($payload['ui_actions'] ?? [])->not->toBeEmpty()
        ->and(Warehouse::query()->where('code', $code)->exists())->toBeTrue();
});

test('CreateWarehouseTool recusa código duplicado', function () {
    $existing = Warehouse::query()->first();

    expect($existing)->not->toBeNull();

    $tool = new CreateWarehouseTool(
        app(WarehousePayloadValidator::class),
        app(WarehouseLookupResolver::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'code' => $existing->code,
            'name' => 'Outro Depósito',
            'branch_id' => $existing->branch_id,
        ],
    ])), true);

    expect($payload['error'] ?? null)->toContain('código')
        ->and($payload['existing_warehouse_id'] ?? null)->toBe($existing->id);
});

test('instruções do agente de depósitos mencionam schema e confirmação', function () {
    $text = (string) (new WarehouseCopilotAgent(
        AiAssistantContext::fromArray(['route' => 'settings.warehouses.index']),
    ))->instructions();

    expect($text)->toContain('GetWarehouseSchemaTool')
        ->and($text)->toContain('RN-IA-02');
});
