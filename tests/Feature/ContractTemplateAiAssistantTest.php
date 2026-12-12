<?php

use App\Ai\Catalog\ContractTemplateAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ContractTemplatePayloadValidator;
use App\Ai\Tools\ContractTemplates\CreateContractTemplateTool;
use App\Ai\Tools\ContractTemplates\GetContractTemplateSchemaTool;
use App\Ai\Tools\ContractTemplates\QueryContractTemplatesTool;
use App\Models\ContractTemplate;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de modelos de contrato usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'fiscal.contract-templates.index']);

    expect($context->contextKey())->toBe('contract_templates')
        ->and($context->isContractTemplateContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('contract-templates');
});

test('GetContractTemplateSchemaTool devolve catálogo', function () {
    $tool = new GetContractTemplateSchemaTool(app(ContractTemplateAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('contract_templates')
        ->and($payload['modelo']['campos_essenciais'])->toHaveKey('name');
});

test('CreateContractTemplateTool persiste modelo', function () {
    $name = 'Modelo IA '.substr(uniqid(), -6);

    $tool = new CreateContractTemplateTool(app(ContractTemplatePayloadValidator::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'name' => $name,
            'type' => 'rental',
            'content' => 'Contrato gerado via IA.',
            'active' => true,
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(ContractTemplate::query()->where('name', $name)->exists())->toBeTrue();
});

test('QueryContractTemplatesTool lista modelos', function () {
    ContractTemplate::query()->firstOrCreate(
        ['name' => 'Modelo IA Query'],
        ['type' => 'rental', 'active' => true],
    );

    $tool = new QueryContractTemplatesTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});
