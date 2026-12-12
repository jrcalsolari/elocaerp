<?php

use App\Ai\Agents\ServiceCopilotAgent;
use App\Ai\Catalog\ServiceAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Support\ServiceLookupResolver;
use App\Ai\Support\ServicePayloadValidator;
use App\Ai\Tools\Cockpit\ListScreenAgentsTool;
use App\Ai\Tools\Products\LookupProductsTool;
use App\Ai\Tools\Services\CreateServiceTool;
use App\Ai\Tools\Services\GetServiceSchemaTool;
use App\Ai\Tools\Services\LookupServicesTool;
use App\Enums\ControlMode;
use App\Models\Product;
use App\Services\Product\ProductService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de serviços usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'services.index']);

    expect($context->contextKey())->toBe('services')
        ->and($context->isServiceContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('services');
});

test('ListScreenAgentsTool inclui agente de serviços', function () {
    $tool = app(ListScreenAgentsTool::class);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect(collect($payload['agents'])->pluck('key'))->toContain('services', 'service-activities');
});

test('GetServiceSchemaTool devolve catálogo operacional', function () {
    $tool = new GetServiceSchemaTool(app(ServiceAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload)->toHaveKeys(['domain', 'modelo', 'lookups', 'tools'])
        ->and($payload['domain'])->toBe('services')
        ->and($payload['modelo']['is_service'])->toBeTrue();
});

test('LookupServicesTool encontra serviço por SKU', function () {
    $service = Product::query()->catalogServices()->first();

    expect($service)->not->toBeNull();

    $tool = new LookupServicesTool;
    $payload = json_decode((string) $tool->handle(new Request(['search' => $service->sku])), true);

    expect($payload['count'])->toBeGreaterThanOrEqual(1)
        ->and(collect($payload['services'])->pluck('id'))->toContain($service->id);
});

test('LookupProductsTool não devolve serviços', function () {
    $service = Product::query()->catalogServices()->first();

    expect($service)->not->toBeNull();

    $tool = new LookupProductsTool;
    $payload = json_decode((string) $tool->handle(new Request(['search' => $service->sku])), true);

    expect(collect($payload['products'] ?? [])->pluck('id'))->not->toContain($service->id);
});

test('CreateServiceTool persiste serviço válido', function () {
    $tool = new CreateServiceTool(
        app(ServicePayloadValidator::class),
        app(ServiceLookupResolver::class),
        app(ProductService::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'name' => 'Serviço IA Teste',
            'sku' => 'SVC-IA-'.uniqid(),
            'unit' => 'UN',
            'sale_price' => 150,
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and($payload['ui_actions'] ?? [])->not->toBeEmpty();

    $service = Product::query()->find($payload['service_id']);

    expect($service)->not->toBeNull()
        ->and($service->is_service)->toBeTrue()
        ->and($service->control_mode)->toBe(ControlMode::Service);
});

test('instruções do agente de serviços mencionam schema e confirmação', function () {
    $text = (string) (new ServiceCopilotAgent(
        AiAssistantContext::fromArray(['route' => 'services.index']),
    ))->instructions();

    expect($text)->toContain('GetServiceSchemaTool')
        ->and($text)->toContain('RN-IA-02');
});

test('ScreenAgentRegistry registra agente de serviços', function () {
    expect(app(ScreenAgentRegistry::class)->get('services')->key())->toBe('services');
});
