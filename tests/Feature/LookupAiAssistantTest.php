<?php

use App\Ai\Catalog\LookupAgentCatalog;
use App\Ai\Catalog\LookupAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Lookups\CreateLookupTool;
use App\Ai\Tools\Lookups\DeleteLookupTool;
use App\Ai\Tools\Lookups\GetLookupSchemaTool;
use App\Ai\Tools\Lookups\QueryLookupsTool;
use App\Models\AddressType;
use App\Models\ContactType;
use App\Models\PartnerOrigin;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

dataset('lookup agents', function () {
    return [
        'contact-types' => ['settings.contact-types.index', 'contact-types', 'contact_type'],
        'address-types' => ['settings.address-types.index', 'address-types', 'address_type'],
        'partner-origins' => ['settings.partner-origins.index', 'partner-origins', 'partner_origin'],
        'partner-classifications' => ['settings.partner-classifications.index', 'partner-classifications', 'partner_classification'],
        'sales-channels' => ['settings.sales-channels.index', 'sales-channels', 'sales_channel'],
    ];
});

test('contexto de lookup resolve agente correto', function (string $route, string $agentKey, string $entityType) {
    $context = AiAssistantContext::fromArray(['route' => $route]);

    expect($context->isLookupContext())->toBeTrue()
        ->and($context->lookupAgentKey())->toBe($agentKey)
        ->and($context->screenAgentKey())->toBe($agentKey)
        ->and($context->contextKey())->toBe($entityType);
})->with('lookup agents');

test('GetLookupSchemaTool devolve catálogo por entidade', function (string $route, string $agentKey) {
    $context = AiAssistantContext::fromArray(['route' => $route]);
    $tool = new GetLookupSchemaTool($context, app(LookupAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['lookup_key'])->toBe($agentKey)
        ->and($payload['modelo']['campos'])->toHaveKey('name');
})->with('lookup agents');

test('CreateLookupTool persiste tipo de contato', function () {
    $name = 'Tipo IA '.substr(uniqid(), -6);
    $context = AiAssistantContext::fromArray(['route' => 'settings.contact-types.index']);
    $tool = new CreateLookupTool($context);
    $payload = json_decode((string) $tool->handle(new Request(['name' => $name])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(ContactType::query()->where('name', $name)->exists())->toBeTrue();
});

test('QueryLookupsTool lista origens de parceiro', function () {
    PartnerOrigin::query()->firstOrCreate(['name' => 'Origem Teste IA'], ['active' => true]);

    $context = AiAssistantContext::fromArray(['route' => 'settings.partner-origins.index']);
    $tool = new QueryLookupsTool($context);
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});

test('DeleteLookupTool bloqueia exclusão do tipo principal de endereço', function () {
    $primary = AddressType::query()->where('is_primary', true)->first();

    expect($primary)->not->toBeNull();

    $context = AiAssistantContext::fromArray(['route' => 'settings.address-types.index']);
    $tool = new DeleteLookupTool($context);
    $payload = json_decode((string) $tool->handle(new Request(['id' => $primary->id])), true);

    expect($payload['error'] ?? '')->toContain('principal');
});

test('LookupAgentCatalog resolve rotas', function () {
    $catalog = app(LookupAgentCatalog::class);

    expect($catalog->resolveKeyFromRoute('settings.contact-types.index'))->toBe('contact-types')
        ->and($catalog->resolveKeyFromRoute('settings.sales-channels.update'))->toBe('sales-channels');
});
