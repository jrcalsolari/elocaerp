<?php

declare(strict_types=1);

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Warehouse;
use App\Services\Automation\AgentAutomationFilter;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('aplica condição TQL no documento do gatilho', function () {
    $filter = app(AgentAutomationFilter::class);

    $branch = Branch::query()->first();
    $warehouseId = Warehouse::query()->value('id');

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'TQL-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
    ]);

    $agent = Agent::query()->create([
        'name' => 'Teste TQL',
        'instructions' => 'x',
        'autonomy' => AgentAutonomy::Fix,
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Fluxo',
        'flow_graph' => ['nodes' => [], 'edges' => []],
        'trigger_config' => ['events' => ['commercial.sale.updated']],
        'filter_config' => [
            'mode' => 'tql',
            'tql' => 'status = "draft"',
            'scope' => 'commercial_document',
        ],
    ]);

    expect($filter->passes($automation, $sale))->toBeTrue();

    $sale->update(['status' => 'approved']);

    expect($filter->passes($automation->fresh(), $sale->fresh()))->toBeFalse();
});

it('aplica TQL no título financeiro vinculado ao documento', function () {
    $filter = app(AgentAutomationFilter::class);

    $branch = Branch::query()->first();
    $warehouseId = Warehouse::query()->value('id');

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'approved',
        'number' => 'FIN-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 100,
        'total' => 100,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
    ]);

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'commercial_document_id' => $sale->id,
        'description' => 'Título teste automação',
        'amount' => 100,
        'due_date' => now()->addDays(5)->toDateString(),
        'issue_date' => now()->toDateString(),
    ]);

    $agent = Agent::query()->create([
        'name' => 'Teste TQL financeiro',
        'instructions' => 'x',
        'autonomy' => AgentAutonomy::Fix,
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Fluxo',
        'flow_graph' => ['nodes' => [], 'edges' => []],
        'trigger_config' => ['events' => ['commercial.sale.updated']],
        'filter_config' => [
            'mode' => 'tql',
            'tql' => 'status = "open"',
            'scope' => 'financial_title',
        ],
    ]);

    expect($filter->passes($automation, $sale))->toBeTrue();
});
