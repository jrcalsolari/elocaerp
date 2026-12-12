<?php

declare(strict_types=1);

use App\Ai\Tools\Automation\GetCommercialDocumentPartiesTool;
use App\Ai\Tools\Automation\ListCustomerCommercialDocumentsTool;
use App\Ai\Tools\Automation\SetCommercialDocumentPartyTool;
use App\Enums\CommercialDocumentType;
use App\Enums\PartnerType;
use App\Models\Agent;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Warehouse;
use App\Services\Automation\CommercialDocumentPartyAutomationService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('lista histórico do cliente com transportadora da venda anterior', function () {
    $service = app(CommercialDocumentPartyAutomationService::class);
    $branch = Branch::query()->first();
    $warehouse = Warehouse::query()->value('id');

    $client = Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => 'Cliente Hist',
        'legal_name' => 'Cliente Hist',
        'document' => '55443322110181',
        'is_client' => true,
    ]);
    $carrier = Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => 'Transp Hist',
        'legal_name' => 'Transp Hist',
        'document' => '66554433220182',
        'is_carrier' => true,
    ]);

    $prev = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'approved',
        'number' => 'VEN-HIST-TOOL',
        'issue_date' => now()->toDateString(),
        'subtotal' => 100,
        'total' => 100,
        'branch_id' => $branch?->id,
        'warehouse_id' => $warehouse,
    ]);
    $prev->attachParty($client->id, 'customer');
    $prev->attachParty($carrier->id, 'carrier');

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'approved',
        'number' => 'VEN-NEW-TOOL',
        'issue_date' => now()->toDateString(),
        'subtotal' => 50,
        'total' => 50,
        'branch_id' => $branch?->id,
        'warehouse_id' => $warehouse,
    ]);
    $sale->attachParty($client->id, 'customer');

    $tool = new ListCustomerCommercialDocumentsTool($service, $sale);
    $json = json_decode((string) $tool->handle(new Request([])), true, 512, JSON_THROW_ON_ERROR);

    expect($json['items'])->not->toBeEmpty()
        ->and($json['items'][0]['number'])->toBe('VEN-HIST-TOOL')
        ->and(collect($json['items'][0]['parties'])->firstWhere('role', 'carrier')['partner_id'])->toBe($carrier->id);
});

it('SetCommercialDocumentPartyTool vincula transportadora no documento', function () {
    $service = app(CommercialDocumentPartyAutomationService::class);
    $agent = Agent::query()->create(['name' => 'Conf', 'instructions' => 'x', 'enabled' => true]);
    $carrier = Partner::query()->where('is_carrier', true)->first()
        ?? Partner::query()->create([
            'type' => PartnerType::Pj,
            'name' => 'Car Tool',
            'legal_name' => 'Car',
            'document' => '77665544330183',
            'is_carrier' => true,
        ]);

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'approved',
        'number' => 'VEN-SET-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $tool = new SetCommercialDocumentPartyTool($service, $sale, $agent);
    $result = json_decode((string) $tool->handle(new Request([
        'partner_id' => $carrier->id,
        'role' => 'carrier',
    ])), true, 512, JSON_THROW_ON_ERROR);

    expect($result['ok'])->toBeTrue();
    expect($sale->fresh()->parties->firstWhere('role', 'carrier')?->partner_id)->toBe($carrier->id);
});

it('GetCommercialDocumentPartiesTool retorna papéis do gatilho', function () {
    $service = app(CommercialDocumentPartyAutomationService::class);
    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'VEN-PARTIES',
        'issue_date' => now()->toDateString(),
        'subtotal' => 1,
        'total' => 1,
    ]);

    $json = json_decode(
        (string) (new GetCommercialDocumentPartiesTool($service, $sale))->handle(new Request([])),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    expect($json['number'])->toBe('VEN-PARTIES')
        ->and($json['type'])->toBe('sale');
});
