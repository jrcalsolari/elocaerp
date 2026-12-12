<?php

declare(strict_types=1);

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Support\Automation\CatalogAgentFactResult;
use App\Support\Automation\ObserveCatalogSweepPolicy;

it('ignora varredura Observe de catálogo sem contexto de registro', function () {
    $facts = new CatalogAgentFactResult(2, [], '2 chamados parados.', ['CH-1']);
    $agent = new Agent([
        'catalog_key' => 'chamado-sem-atualizacao',
        'autonomy' => AgentAutonomy::Observe,
    ]);

    expect(ObserveCatalogSweepPolicy::shouldBypassModel($agent, $facts, null, null, null))->toBeTrue();

    $document = new CommercialDocument(['type' => CommercialDocumentType::Ticket]);

    expect(ObserveCatalogSweepPolicy::shouldBypassModel($agent, $facts, $document, null, null))->toBeFalse();
});

it('não ignora quando autonomia permite correção', function () {
    $facts = new CatalogAgentFactResult(1, [], '1 pendência.', ['X']);
    $agent = new Agent([
        'catalog_key' => 'chamados-sem-responsavel',
        'autonomy' => AgentAutonomy::Fix,
    ]);

    expect(ObserveCatalogSweepPolicy::shouldBypassModel($agent, $facts, null, null, null))->toBeFalse();
});

it('não ignora sem fatos de catálogo', function () {
    $agent = new Agent([
        'catalog_key' => null,
        'autonomy' => AgentAutonomy::Observe,
    ]);

    expect(ObserveCatalogSweepPolicy::shouldBypassModel($agent, null, null, null, null))->toBeFalse();
});

it('não ignora varredura com título financeiro no gatilho', function () {
    $facts = new CatalogAgentFactResult(1, [], 'Título vencido.', ['Desc']);
    $agent = new Agent([
        'catalog_key' => 'cobrador',
        'autonomy' => AgentAutonomy::Observe,
    ]);
    $title = new FinancialTitle(['description' => 'Teste']);

    expect(ObserveCatalogSweepPolicy::shouldBypassModel($agent, $facts, null, $title, null))->toBeFalse();
});
