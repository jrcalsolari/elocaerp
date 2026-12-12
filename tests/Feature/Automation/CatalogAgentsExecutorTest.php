<?php

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Automation\Agents\CatalogAgentsExecutor;
use App\Services\Automation\CatalogAgentFactsResolver;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('expedidor avalia locação com type enum sem converter para string', function () {
    $rental = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => 'approved',
        'number' => 'LOC-EXP-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 100,
        'total' => 100,
    ]);

    $agent = catalogAgentForTest('expedidor');

    $result = app(CatalogAgentsExecutor::class)->execute($agent, $rental->fresh());

    expect($result['summary'])->toContain('falta reserva operacional');
    expect($result['changed'])->toBeFalse();
});

it('varredura orcamento-sem-retorno lista orçamentos parados', function () {
    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Quotation,
        'status' => 'open',
        'number' => 'ORC-STALE-'.uniqid(),
        'issue_date' => now()->subDays(10)->toDateString(),
        'subtotal' => 500,
        'total' => 500,
        'created_at' => now()->subDays(10),
        'updated_at' => now()->subDays(10),
    ]);

    $agent = catalogAgentForTest('orcamento-sem-retorno');

    $result = app(CatalogAgentsExecutor::class)->execute($agent, null);

    expect($result['summary'])->toContain('orçamento');
    expect($result['summary'])->not->toContain('nenhuma ação automática');
});

it('varredura envio-pendente conta envios abertos', function () {
    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Shipment,
        'status' => 'pending',
        'number' => 'ENV-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 0,
        'total' => 0,
    ]);

    $agent = catalogAgentForTest('envio-pendente');

    $result = app(CatalogAgentsExecutor::class)->execute($agent, null);

    expect($result['summary'])->toContain('envio');
    expect($result['summary'])->not->toContain('nenhuma ação automática');
});

it('varredura chamado-sem-atualizacao detecta chamados parados', function () {
    $this->travel(-10)->days();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Ticket,
        'status' => 'open',
        'number' => 'CH-PARADO-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 0,
        'total' => 0,
    ]);

    $this->travelBack();

    $agent = catalogAgentForTest('chamado-sem-atualizacao');
    $facts = app(CatalogAgentFactsResolver::class)->resolve('chamado-sem-atualizacao');

    $result = app(CatalogAgentsExecutor::class)->execute($agent, null);

    expect($facts->count)->toBeGreaterThanOrEqual(1)
        ->and($result['summary'])->toContain($facts->summaryText)
        ->and($result['summary'])->not->toContain('nenhuma ação automática');
});

it('demais chaves diárias retornam resumo de varredura', function (string $catalogKey) {
    $agent = catalogAgentForTest($catalogKey);

    $result = app(CatalogAgentsExecutor::class)->execute($agent, null);

    expect($result['summary'])->not->toContain('nenhuma ação automática');
    expect($result['changed'])->toBeFalse();
})->with([
    'reserva-sem-movimento',
    'vistoria-aberta',
    'venda-sem-faturamento',
    'pagar-vencendo',
    'receber-sem-baixa',
    'nota-rascunho-antiga',
    'locacao-sem-nf',
    'os-campo-pendente',
    'estoque-minimo',
    'transferencia-pendente',
    'parceiro-incompleto',
    'produto-sem-dado-fiscal',
]);
