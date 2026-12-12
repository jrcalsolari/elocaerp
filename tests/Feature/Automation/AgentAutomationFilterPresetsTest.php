<?php

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Warehouse;
use App\Services\Automation\AgentAutomationFilter;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function automationWithFilter(array $filter): AgentAutomation
{
    $agent = Agent::query()->create([
        'name' => 'Teste filtros',
        'instructions' => 'x',
        'autonomy' => AgentAutonomy::Fix,
    ]);

    return AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Fluxo',
        'flow_graph' => ['nodes' => [], 'edges' => []],
        'trigger_config' => ['events' => ['commercial.sale.updated']],
        'filter_config' => $filter,
    ]);
}

it('combina atalhos com OU', function () {
    $filter = app(AgentAutomationFilter::class);
    $branch = Branch::query()->first();
    $warehouseId = Warehouse::query()->value('id');

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'OU-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
    ]);

    $automation = automationWithFilter([
        'mode' => 'preset',
        'preset_match' => 'any',
        'missing_data' => true,
        'unassigned_ticket' => true,
    ]);

    expect($filter->passes($automation, $sale))->toBeTrue();
});

it('combina atalhos com E', function () {
    $filter = app(AgentAutomationFilter::class);
    $branch = Branch::query()->first();
    $warehouseId = Warehouse::query()->value('id');

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'E-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
    ]);

    $automation = automationWithFilter([
        'mode' => 'preset',
        'preset_match' => 'all',
        'missing_data' => true,
        'unassigned_ticket' => true,
    ]);

    expect($filter->passes($automation, $sale))->toBeFalse();
});
