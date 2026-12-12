<?php

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Enums\PartnerType;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Warehouse;
use App\Services\Automation\AgentAutomationFilter;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('filtra venda que já tem transportadora', function () {
    $filter = app(AgentAutomationFilter::class);

    $branch = Branch::query()->first();
    $warehouseId = Warehouse::query()->value('id');

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'FILT-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
    ]);

    $agent = Agent::query()->create([
        'name' => 'Conferente',
        'instructions' => 'x',
        'autonomy' => AgentAutonomy::Fix,
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Fluxo',
        'flow_graph' => ['nodes' => [], 'edges' => []],
        'trigger_config' => ['events' => ['commercial.sale.updated']],
        'filter_config' => ['missing_data' => true],
    ]);

    expect($filter->passes($automation, $sale))->toBeTrue();

    $carrier = Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => 'Transp Filtro',
        'legal_name' => 'Transp Filtro',
        'document' => '33444555000183',
        'is_carrier' => true,
    ]);
    $sale->attachParty($carrier->id, 'carrier');

    expect($filter->passes($automation->fresh(), $sale->fresh()))->toBeFalse();
});
