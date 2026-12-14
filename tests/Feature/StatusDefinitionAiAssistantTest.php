<?php

use App\Ai\Catalog\StatusDefinitionAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\StatusDefinitions\CreateStatusDefinitionTool;
use App\Ai\Tools\StatusDefinitions\GetStatusDefinitionSchemaTool;
use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de situações resolve agente', function () {
    $context = AiAssistantContext::fromArray(['route' => 'settings.statuses.index']);

    expect($context->isStatusDefinitionContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('statuses');
});

test('GetStatusDefinitionSchemaTool devolve entity types', function () {
    $tool = new GetStatusDefinitionSchemaTool(app(StatusDefinitionAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['entity_types'])->not->toBeEmpty();
});

test('CreateStatusDefinitionTool persiste situação', function () {
    $key = 'qa_'.substr(uniqid(), -6);
    $tool = new CreateStatusDefinitionTool;
    $payload = json_decode((string) $tool->handle(new Request([
        'entity_type' => EntityType::Partner->value,
        'base_status' => 'active',
        'key' => $key,
        'label' => 'Situação Teste IA',
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(StatusDefinition::query()->where('key', $key)->value('base_status'))->toBe('active');

    $withoutBase = json_decode((string) $tool->handle(new Request([
        'entity_type' => EntityType::Partner->value,
        'label' => 'Sem base',
    ])), true);

    expect($withoutBase['error'] ?? null)->toBe('Validação falhou.');
});
