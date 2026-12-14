<?php

use App\Ai\Catalog\DatabaseSchemaCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\CommercialDocuments\GetCommercialDocumentSchemaTool;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('o schema dos documentos comerciais traz as colunas das tabelas pedidas', function () {
    $tool = new GetCommercialDocumentSchemaTool(
        AiAssistantContext::fromArray(['route' => 'operation.shipments.index']),
        app(DatabaseSchemaCatalog::class),
    );

    $result = json_decode((string) $tool->handle(new Request([])), true);
    $documentColumns = collect($result['tables']['commercial_documents'])->pluck('name');

    expect($documentColumns)->toContain('number', 'type', 'status')
        ->and(collect($result['tables']['commercial_document_items'])->pluck('name'))->toContain('product_id', 'quantity');
});
