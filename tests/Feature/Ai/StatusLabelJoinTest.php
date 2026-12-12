<?php

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\CommercialDocuments\QueryCommercialDocumentsTool;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\StatusDefinition;
use App\Support\Status\StatusDefinitionJoin;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('copiloto comercial mostra a situação com o nome cadastrado em Status, não a chave', function () {
    withTenant(function () {
        StatusDefinition::query()
            ->where('entity_type', EntityType::Sale->value)
            ->where('key', 'draft')
            ->update(['label' => 'Orçamento interno']);

        CommercialDocument::query()->create(['type' => 'sale', 'status' => 'draft', 'number' => 'VEN-LABEL-1', 'total' => 150, 'issue_date' => now()->toDateString()]);

        $tool = new QueryCommercialDocumentsTool(AiAssistantContext::fromArray(['route' => 'operation.sales.index']));
        $payload = json_decode((string) $tool->handle(new Request([])), true);
        $draft = collect($payload['by_status'])->firstWhere('status', 'draft');
        $row = collect($payload['rows'])->firstWhere('number', 'VEN-LABEL-1');

        $filtered = json_decode((string) $tool->handle(new Request(['status' => 'Orçamento interno'])), true);

        expect($draft['status_label'])->toBe('Orçamento interno')
            ->and($row['status_label'])->toBe('Orçamento interno')
            ->and(collect($filtered['rows'])->pluck('number'))->toContain('VEN-LABEL-1');
    });
});

test('contagem por situação usa o catálogo do tipo de cada documento', function () {
    withTenant(function () {
        CommercialDocument::query()->create(['type' => 'sale', 'status' => 'draft', 'number' => 'VEN-MIX-1', 'total' => 10]);
        CommercialDocument::query()->create(['type' => 'purchase_order', 'status' => 'draft', 'number' => 'PED-MIX-1', 'total' => 10]);

        $saleLabel = StatusDefinition::query()->where('entity_type', 'sale')->where('key', 'draft')->value('label');
        $purchaseLabel = StatusDefinition::query()->where('entity_type', 'purchase')->where('key', 'draft')->value('label');

        $counts = StatusDefinitionJoin::countByLabel(
            CommercialDocument::query()->whereIn('number', ['VEN-MIX-1', 'PED-MIX-1']),
        );

        expect($counts->keys()->all())->toContain($saleLabel, $purchaseLabel)
            ->and($counts->keys()->all())->not->toContain('draft');
    });
});
