<?php

use App\Ai\Catalog\FiscalInterstateRateAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FiscalInterstateRatePayloadValidator;
use App\Ai\Tools\InterstateRates\CreateInterstateRateTool;
use App\Ai\Tools\InterstateRates\GetInterstateRateSchemaTool;
use App\Ai\Tools\InterstateRates\QueryInterstateRatesTool;
use App\Models\FiscalInterstateRate;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto de ICMS interestadual usa chave isolada', function () {
    $context = AiAssistantContext::fromArray(['route' => 'fiscal.interstate-rates.index']);

    expect($context->contextKey())->toBe('interstate_rates')
        ->and($context->isInterstateRateContext())->toBeTrue()
        ->and($context->screenAgentKey())->toBe('interstate-rates');
});

test('GetInterstateRateSchemaTool devolve catálogo', function () {
    $tool = new GetInterstateRateSchemaTool(app(FiscalInterstateRateAgentSchema::class));
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['domain'])->toBe('interstate_rates')
        ->and($payload['modelo']['campos_essenciais'])->toHaveKeys(['origin_state', 'dest_state', 'rate_percent']);
});

test('CreateInterstateRateTool persiste par UF no catálogo central', function () {
    FiscalInterstateRate::query()
        ->where('origin_state', 'SP')
        ->where('dest_state', 'RJ')
        ->delete();

    $tool = new CreateInterstateRateTool(app(FiscalInterstateRatePayloadValidator::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'payload' => [
            'origin_state' => 'SP',
            'dest_state' => 'RJ',
            'rate_percent' => 12,
            'active' => true,
        ],
    ])), true);

    expect($payload['success'] ?? false)->toBeTrue()
        ->and(FiscalInterstateRate::query()->where('origin_state', 'SP')->where('dest_state', 'RJ')->exists())->toBeTrue();
});

test('QueryInterstateRatesTool lista alíquotas', function () {
    FiscalInterstateRate::query()->firstOrCreate(
        ['origin_state' => 'MG', 'dest_state' => 'SP'],
        ['rate_percent' => 12, 'active' => true],
    );

    $tool = new QueryInterstateRatesTool;
    $payload = json_decode((string) $tool->handle(new Request([])), true);

    expect($payload['total'])->toBeGreaterThanOrEqual(1);
});
