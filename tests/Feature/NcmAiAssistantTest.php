<?php

use App\Ai\Catalog\NcmAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\NcmPayloadValidator;
use App\Ai\Tools\Ncms\CreateNcmTool;
use App\Ai\Tools\Ncms\GetNcmSchemaTool;
use App\Ai\Tools\Ncms\QueryNcmsTool;
use App\Models\Ncm;
use App\Services\Integrations\BrasilApiNcmService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de NCM usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'fiscal.ncms.index']);

    expect($context->contextKey())->toBe('ncms')
        ->and($context->isNcmContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('ncms');
});

test('GetNcmSchemaTool devolve catálogo', function () {
    $tool = new GetNcmSchemaTool(app(NcmAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('ncms')
        ->and($payload['modelo']['campos_essenciais'])->toHaveKeys(['code', 'description']);
});

test('CreateNcmTool normaliza código de 8 dígitos', function () {
    $code = '8471'.substr((string) random_int(1000, 9999), 0, 4);

    $tool = new CreateNcmTool(
        app(NcmPayloadValidator::class),
        app(BrasilApiNcmService::class),
    );

    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'code' => $code,
            'description' => 'NCM teste IA',
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(Ncm::query()->where('code', $code)->exists())->toBeTrue();
});

test('QueryNcmsTool lista NCMs', function () {
    Ncm::query()->firstOrCreate(
        ['code' => '01012100'],
        ['description' => 'Cavalos reprodutores', 'synced_at' => now()],
    );

    $tool = new QueryNcmsTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});
