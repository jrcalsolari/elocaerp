<?php

use App\Ai\Catalog\OperationNatureAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\OperationNaturePayloadValidator;
use App\Ai\Tools\OperationNatures\CreateOperationNatureTool;
use App\Ai\Tools\OperationNatures\GetOperationNatureSchemaTool;
use App\Ai\Tools\OperationNatures\QueryOperationNaturesTool;
use App\Models\OperationNature;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de naturezas usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'fiscal.operation-natures.index']);

    expect($context->contextKey())->toBe('operation_natures')
        ->and($context->isOperationNatureContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('operation-natures');
});

test('GetOperationNatureSchemaTool devolve catálogo', function () {
    $tool = new GetOperationNatureSchemaTool(app(OperationNatureAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('operation_natures')
        ->and($payload['modelo']['campos_essenciais'])->toHaveKey('name');
});

test('CreateOperationNatureTool persiste natureza', function () {
    $name = 'Natureza IA '.substr(uniqid(), -6);

    $tool = new CreateOperationNatureTool(app(OperationNaturePayloadValidator::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'name' => $name,
            'pattern' => 'sale',
            'direction' => 'outbound',
            'active' => true,
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(OperationNature::query()->where('name', $name)->exists())->toBeTrue();
});

test('QueryOperationNaturesTool lista naturezas', function () {
    OperationNature::query()->firstOrCreate(
        ['name' => 'Natureza IA Query'],
        ['pattern' => 'sale', 'active' => true],
    );

    $tool = new QueryOperationNaturesTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});
