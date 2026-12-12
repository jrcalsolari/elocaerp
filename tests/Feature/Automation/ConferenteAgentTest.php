<?php

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Enums\PartnerType;
use App\Models\Agent;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Warehouse;
use App\Services\Automation\Agents\ConferenteAgentExecutor;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('preenche transportadora na venda com base no histórico do cliente', function () {
    $branch = Branch::query()->first();
    $warehouseId = Warehouse::query()->value('id');

    $client = Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => 'Cliente Teste',
        'legal_name' => 'Cliente Teste',
        'document' => '11222333000181',
        'is_client' => true,
    ]);
    $carrier = Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => 'RodoX',
        'legal_name' => 'RodoX',
        'document' => '22333444000182',
        'is_carrier' => true,
    ]);

    $previous = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'VEN-PREV-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 100,
        'total' => 100,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
    ]);
    $previous->attachParty($client->id, 'customer');
    $previous->attachParty($carrier->id, 'carrier');

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'VEN-NEW-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 50,
        'total' => 50,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
    ]);
    $sale->attachParty($client->id, 'customer');

    $agent = Agent::query()->create([
        'name' => 'Conferente',
        'instructions' => 'test',
        'autonomy' => AgentAutonomy::Fix,
        'enabled' => true,
    ]);

    $result = app(ConferenteAgentExecutor::class)->execute($agent, $sale->fresh());

    expect($result['changed'])->toBeTrue();
    expect($sale->fresh()->parties->firstWhere('role', 'carrier')?->partner_id)->toBe($carrier->id);
});

it('não falha quando não há histórico de transportadora para o cliente', function () {
    $branch = Branch::query()->first();
    $warehouseId = Warehouse::query()->value('id');

    $client = Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => 'Cliente Sem Histórico',
        'legal_name' => 'Cliente Sem Histórico',
        'document' => '33222333000181',
        'is_client' => true,
    ]);

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'VEN-SEM-HIST-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 50,
        'total' => 50,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
    ]);
    $sale->attachParty($client->id, 'customer');

    $agent = Agent::query()->create([
        'name' => 'Conferente',
        'instructions' => 'test',
        'autonomy' => AgentAutonomy::Fix,
        'enabled' => true,
    ]);

    $result = app(ConferenteAgentExecutor::class)->execute($agent, $sale->fresh());

    expect($result['changed'])->toBeFalse();
    expect($sale->fresh()->parties->firstWhere('role', 'carrier'))->toBeNull();
});
