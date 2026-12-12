<?php

use App\Enums\FiscalDocumentType;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\AgentRun;
use App\Models\Branch;
use App\Models\FiscalDocument;
use App\Services\Automation\AgentCatalogInstaller;
use App\Services\Notifications\DomainNotificationDispatcher;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
});

it('dispara fluxo Explicar rejeição fiscal ao rejeitar documento', function () {
    $agent = Agent::query()->where('catalog_key', 'nota-rejeitada')->firstOrFail();
    $flow = AgentAutomation::query()
        ->where('agent_id', $agent->id)
        ->firstOrFail();

    AgentAutomation::query()->update(['enabled' => false]);
    $flow->update(['enabled' => true]);

    $branch = Branch::query()->firstOrFail();
    $fiscal = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'rejected',
        'status_code' => '573',
        'status_message' => 'Duplicidade de NF-e',
        'number' => '42',
        'series' => '1',
        'model' => '55',
        'environment' => 'homologation',
        'subtotal' => 100,
        'total' => 100,
        'gross_amount' => 100,
        'branch_id' => $branch->id,
    ]);

    app(DomainNotificationDispatcher::class)->fiscalDocumentRejected($fiscal);

    $run = AgentRun::query()
        ->where('agent_automation_id', $flow->id)
        ->latest('created_at')
        ->first();

    expect($run)->not->toBeNull();
    expect($run->status)->toBe('completed');
    expect($run->subject_type)->toBe(FiscalDocument::class);
    expect($run->subject_id)->toBe($fiscal->id);
    expect($run->summary)->toContain('Duplicidade de NF-e');
});
