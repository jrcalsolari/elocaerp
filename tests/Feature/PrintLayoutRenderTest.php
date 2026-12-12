<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\CommercialItemIntent;
use App\Models\CommercialDocument;
use App\Models\ContractTemplate;
use App\Models\Product;
use App\Services\PrintLayouts\PrintLayoutService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(PrintLayoutService::class)->ensureDefaults();
});

test('impressão comercial de orçamento usa layout padrão', function () {
    $document = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Quotation,
        'status' => CommercialDocumentStatus::Draft,
        'number' => 'ORC-2026-001',
        'total' => 1500,
        'subtotal' => 1500,
        'notes' => 'Orçamento de teste layout',
    ]);

    $this->get(route('commercial.documents.print', $document))
        ->assertOk()
        ->assertSee('ORC-2026-001', false)
        ->assertSee('Orçamento de teste layout', false);
});

test('impressão comercial format pdf retorna application/pdf', function () {
    $document = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Quotation,
        'status' => CommercialDocumentStatus::Draft,
        'number' => 'ORC-2026-PDF',
        'total' => 900,
        'subtotal' => 900,
        'notes' => 'PDF layout',
    ]);

    $response = $this->get(route('commercial.documents.print', $document).'?format=pdf');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
});

test('impressão de contrato inclui cláusulas do template', function () {
    ContractTemplate::query()->update(['active' => false]);

    ContractTemplate::query()->create([
        'name' => 'Contrato locação teste',
        'type' => 'rental',
        'content' => 'CLÁUSULA TESTE — Objeto da locação conforme proposta.',
        'active' => true,
    ]);

    $document = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => CommercialDocumentStatus::Approved,
        'number' => 'LOC-2026-001',
        'total' => 2500,
    ]);

    $this->get(route('fiscal.contracts.print', $document))
        ->assertOk()
        ->assertSee('CLÁUSULA TESTE', false)
        ->assertSee('LOC-2026-001', false);
});

test('impressão de orçamento indica locação no item com destino comercial', function () {
    $product = Product::query()->where('is_service', false)->first();

    $document = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Quotation,
        'status' => CommercialDocumentStatus::Draft,
        'number' => 'ORC-2026-INTENT',
        'total' => 450,
        'subtotal' => 450,
    ]);

    $document->items()->create([
        'product_id' => $product->id,
        'description' => 'Gerador híbrido QA',
        'commercial_intent' => CommercialItemIntent::Rental,
        'quantity' => 1,
        'unit_price' => 350,
        'total' => 350,
        'sort_order' => 0,
    ]);

    $document->items()->create([
        'product_id' => $product->id,
        'description' => 'Gerador venda QA',
        'commercial_intent' => CommercialItemIntent::Sale,
        'quantity' => 1,
        'unit_price' => 100,
        'total' => 100,
        'sort_order' => 1,
    ]);

    $this->get(route('commercial.documents.print', $document))
        ->assertOk()
        ->assertSee('Gerador híbrido QA (Locação)', false)
        ->assertSee('Gerador venda QA', false)
        ->assertDontSee('Gerador venda QA (Locação)', false);
});

test('impressão de locação indica destino comercial nos itens', function () {
    $product = Product::query()->where('is_service', false)->first();

    $document = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => CommercialDocumentStatus::Approved,
        'number' => 'LOC-2026-INTENT',
        'total' => 200,
        'subtotal' => 200,
    ]);

    $document->items()->create([
        'product_id' => $product->id,
        'description' => 'Andaime QA',
        'quantity' => 1,
        'unit_price' => 200,
        'total' => 200,
        'sort_order' => 0,
    ]);

    $this->get(route('commercial.documents.print', $document))
        ->assertOk()
        ->assertSee('Andaime QA (Locação)', false);
});
