<?php

use App\Ai\Agents\FiscalRejectionCopilotAgent;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FiscalRejectionToolRegistry;
use App\Ai\Tools\FiscalRejection\ExplainSefazStatusTool;
use App\Ai\Tools\FiscalRejection\GetFiscalRejectionContextTool;
use App\Ai\Tools\FiscalRejection\ProposeRetransmitFiscalDocumentTool;
use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\Warehouse;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\FiscalRejectionContextBuilder;
use App\Support\Fiscal\SefazStatusCatalog;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('contexto fiscal.rejection isola conversas por documento e agente', function () {
    $context = AiAssistantContext::fromArray([
        'route' => 'fiscal.rejection',
        'fiscal_document_id' => '11111111-1111-1111-1111-111111111111',
        'selected_agent' => 'tax-groups',
    ]);

    expect($context->isFiscalRejectionContext())->toBeTrue()
        ->and($context->contextKey())->toBe('fiscal_rejection.11111111-1111-1111-1111-111111111111.tax-groups')
        ->and($context->screenAgentKey())->toBe('tax-groups');
});

test('GetFiscalRejectionContextTool retorna snapshot para NF-e rejeitada', function () {
    $branch = Branch::query()->first();
    $sale = CommercialDocument::query()->create([
        'type' => 'sale',
        'status' => 'approved',
        'number' => 'VEN-IA-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 100,
        'total' => 100,
        'branch_id' => $branch->id,
        'warehouse_id' => Warehouse::query()->value('id'),
    ]);

    $fiscal = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'rejected',
        'status_code' => '573',
        'status_message' => 'Duplicidade de NF-e',
        'number' => '99',
        'series' => '1',
        'model' => '55',
        'environment' => 'homologation',
        'subtotal' => 100,
        'total' => 100,
        'gross_amount' => 100,
        'branch_id' => $branch->id,
        'commercial_document_id' => $sale->id,
    ]);

    $aiContext = AiAssistantContext::fromArray([
        'route' => 'fiscal.rejection',
        'fiscal_document_id' => $fiscal->id,
    ]);

    $tool = new GetFiscalRejectionContextTool($aiContext, app(FiscalRejectionContextBuilder::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'fiscal_document_id' => $fiscal->id,
    ])), true);

    expect($payload['fiscal_document']['status'])->toBe('rejected')
        ->and($payload['fiscal_document']['status_code'])->toBe('573')
        ->and($payload['parametrization_missing'])->toBeArray()
        ->and($payload['erp_action_plan'])->toBeArray()
        ->and($payload['erp_knowledge']['navegacao'])->toHaveKey('tributacao')
        ->and($payload['suggested_specialists'])->not->toBeEmpty();
});

test('erp_action_plan inclui IBS/CBS quando motivo cita CBS', function () {
    $branch = Branch::query()->first();
    $fiscal = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'rejected',
        'status_code' => '1037',
        'status_message' => 'Rejeição: Alíquota da CBS inválida [nItem: 1]',
        'series' => '1',
        'model' => '55',
        'environment' => 'homologation',
        'subtotal' => 10,
        'total' => 10,
        'gross_amount' => 10,
        'branch_id' => $branch->id,
    ]);

    $snapshot = app(FiscalRejectionContextBuilder::class)->build($fiscal);
    $titles = collect($snapshot['erp_action_plan'])->pluck('title')->implode(' ');

    expect($titles)->toContain('IBS/CBS');
});

test('ExplainSefazStatusTool explica cStat catalogado', function () {
    $tool = new ExplainSefazStatusTool(app(SefazStatusCatalog::class));
    $payload = json_decode((string) $tool->handle(new Request(['status_code' => '573'])), true);

    expect($payload['code'])->toBe('573')
        ->and($payload['title'])->toContain('Duplicidade');
});

test('bootstrap HTTP exige documento rejeitado', function () {
    $branch = Branch::query()->first();
    $fiscal = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'draft',
        'series' => '1',
        'model' => '55',
        'environment' => 'homologation',
        'subtotal' => 10,
        'total' => 10,
        'gross_amount' => 10,
        'branch_id' => $branch->id,
    ]);

    $this->getJson(route('ai.fiscal-rejection.bootstrap', ['fiscal_document_id' => $fiscal->id]))
        ->assertStatus(422);
});

test('bootstrap HTTP retorna catálogo para rejeitada', function () {
    $branch = Branch::query()->first();
    $fiscal = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'rejected',
        'status_code' => '656',
        'status_message' => 'Consumo indevido',
        'series' => '1',
        'model' => '55',
        'environment' => 'homologation',
        'subtotal' => 10,
        'total' => 10,
        'gross_amount' => 10,
        'branch_id' => $branch->id,
    ]);

    $this->getJson(route('ai.fiscal-rejection.bootstrap', ['fiscal_document_id' => $fiscal->id]))
        ->assertOk()
        ->assertJsonPath('fiscal_document_id', $fiscal->id)
        ->assertJsonStructure(['agent_catalog', 'correction_tools', 'entities']);
});

test('instruções do analista de rejeição citam context tool e retransmissão', function () {
    $text = (string) (new FiscalRejectionCopilotAgent(
        AiAssistantContext::fromArray([
            'route' => 'fiscal.rejection',
            'fiscal_document_id' => '22222222-2222-2222-2222-222222222222',
            'rejection_detail' => '573 — teste',
        ]),
    ))->instructions();

    expect($text)->toContain('GetFiscalRejectionContextTool')
        ->and($text)->toContain('ProposeRetransmitFiscalDocumentTool')
        ->and($text)->toContain('RN-IA-02')
        ->and($text)->toContain('erp_action_plan');
});

test('ProposeRetransmitFiscalDocumentTool rejeita documento autorizado', function () {
    $branch = Branch::query()->first();
    $fiscal = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'authorized',
        'number' => '1',
        'series' => '1',
        'model' => '55',
        'environment' => 'homologation',
        'subtotal' => 10,
        'total' => 10,
        'gross_amount' => 10,
        'branch_id' => $branch->id,
    ]);

    $context = AiAssistantContext::fromArray([
        'route' => 'fiscal.rejection',
        'fiscal_document_id' => $fiscal->id,
    ]);

    $tool = new ProposeRetransmitFiscalDocumentTool($context, app(FiscalDocumentService::class));
    $payload = json_decode((string) $tool->handle(new Request([
        'fiscal_document_id' => $fiscal->id,
    ])), true);

    expect($payload['error'] ?? null)->toContain('não pode ser retransmitido');
});

test('registry de rejeição fiscal instancia UpdatePartnerTool corretamente', function () {
    $context = AiAssistantContext::fromArray([
        'route' => 'fiscal.rejection',
        'fiscal_document_id' => '33333333-3333-3333-3333-333333333333',
    ]);

    $tools = app(FiscalRejectionToolRegistry::class)->instances($context);

    expect($tools)->not->toBeEmpty();
});

test('chat store aceita contexto fiscal.rejection', function () {
    FiscalRejectionCopilotAgent::fake(['A CBS do item 1 está inconsistente; ajuste o grupo tributário.']);

    $branch = Branch::query()->first();
    $fiscal = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'rejected',
        'status_code' => '1037',
        'status_message' => 'Rejeição: Alíquota da CBS inválida [nItem: 1]',
        'series' => '1',
        'model' => '55',
        'environment' => 'homologation',
        'subtotal' => 10,
        'total' => 10,
        'gross_amount' => 10,
        'branch_id' => $branch->id,
    ]);

    $this->postJson(route('ai.chat.store'), [
        'message' => 'Explique a rejeição',
        'context' => [
            'route' => 'fiscal.rejection',
            'fiscal_document_id' => $fiscal->id,
            'selected_agent' => 'fiscal-nfe-rejection',
            'rejection_detail' => '1037 — CBS inválida',
        ],
    ])->assertOk();
});

test('análise inicial da rejeição pode ficar oculta na UI mantendo histórico', function () {
    FiscalRejectionCopilotAgent::fake(['Diagnóstico longo que não deve aparecer no chat.']);

    $branch = Branch::query()->first();
    $fiscal = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'rejected',
        'status_code' => '1037',
        'status_message' => 'Rejeição: Alíquota da CBS inválida [nItem: 1]',
        'series' => '1',
        'model' => '55',
        'environment' => 'homologation',
        'subtotal' => 10,
        'total' => 10,
        'gross_amount' => 10,
        'branch_id' => $branch->id,
    ]);

    $response = $this->postJson(route('ai.chat.store'), [
        'message' => 'Prompt interno de bootstrap',
        'ui_hidden' => true,
        'context' => [
            'route' => 'fiscal.rejection',
            'fiscal_document_id' => $fiscal->id,
            'selected_agent' => 'fiscal-nfe-rejection',
            'rejection_detail' => '1037 — CBS inválida',
        ],
    ])->assertOk();

    $messages = $response->json('conversation.messages');

    expect($messages)->toHaveCount(2)
        ->and($messages[0]['metadata']['ui_hidden'] ?? false)->toBeTrue()
        ->and($messages[1]['metadata']['ui_hidden'] ?? false)->toBeTrue()
        ->and($messages[1]['content'])->toContain('Diagnóstico longo');
});
