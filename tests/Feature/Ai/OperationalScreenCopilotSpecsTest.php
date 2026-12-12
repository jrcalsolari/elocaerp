<?php

use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Tools\Entity\QueryEntityTool;
use App\Enums\EntityType;
use App\Models\FieldPending;
use App\Models\StatusDefinition;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function queryOperationalSpec(string $key, array $arguments = []): array
{
    $spec = app(EntitySpecCatalog::class)->get($key);
    $tool = new QueryEntityTool($spec, AiAssistantContext::fromArray(['route' => $spec->route]));

    return json_decode((string) $tool->handle(new Request($arguments)), true);
}

test('telas operacionais usam o copiloto genérico só para consulta', function (string $route, string $key) {
    $context = AiAssistantContext::fromArray(['route' => $route]);
    $tools = collect(app(ScreenAgentRegistry::class)->get($key)->makeAgent(auth()->user(), $context, [])->tools())
        ->map(fn ($tool) => class_basename($tool));

    expect($context->screenAgentKey())->toBe($key)
        ->and($tools->all())->toContain('QueryEntityTool')
        ->not->toContain('CreateEntityRecordTool', 'UpdateEntityRecordTool', 'DeleteEntityRecordTool');
})->with([
    ['field.visits.index', 'field-visits'],
    ['field.pendings.index', 'field-pendings'],
    ['fiscal.documents.index', 'fiscal-documents'],
    ['products.equipments.index', 'equipments'],
    ['stock.movements.index', 'stock-movements'],
    ['stock.transfers.index', 'stock-transfers'],
    ['stock.index', 'stock-balances'],
]);

test('consulta de pendências mostra a situação com o nome cadastrado em Status', function () {
    StatusDefinition::query()->updateOrCreate(
        ['entity_type' => EntityType::FieldPending->value, 'key' => 'open'],
        ['label' => 'Aguardando técnico', 'sort_order' => 1],
    );
    FieldPending::query()->create(['title' => 'Trocar filtro copiloto', 'status' => 'open']);

    $payload = queryOperationalSpec('field-pendings', ['search' => 'filtro copiloto']);
    $open = collect($payload['by_status'])->firstWhere('status', 'open');

    expect($payload['rows'][0]['status_label'])->toBe('Aguardando técnico')
        ->and($open['status_label'])->toBe('Aguardando técnico')
        ->and($open['count'])->toBe(1);
});

test('filtro TQL da tela também recorta os totais por situação', function () {
    FieldPending::query()->create(['title' => 'Pendência aberta TQL', 'status' => 'open']);
    FieldPending::query()->create(['title' => 'Pendência resolvida TQL', 'status' => 'resolved', 'resolved_at' => now()]);

    $payload = queryOperationalSpec('field-pendings', ['tql' => 'status = "resolved"']);

    expect(collect($payload['by_status'])->pluck('status')->all())->toBe(['resolved'])
        ->and(collect($payload['rows'])->pluck('title'))->toContain('Pendência resolvida TQL')->not->toContain('Pendência aberta TQL');
});
