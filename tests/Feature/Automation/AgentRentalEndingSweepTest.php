<?php

declare(strict_types=1);

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Jobs\Automation\ExecuteAgentWorkflowJob;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Warehouse;
use App\Services\Automation\AgentAutomationFilter;
use App\Services\Automation\AgentIntervalTickService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('avalia locação no preset de término', function () {
    $filter = app(AgentAutomationFilter::class);
    $branch = Branch::query()->first();
    $warehouseId = Warehouse::query()->value('id');

    $endingSoon = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => 'approved',
        'number' => 'LOC-END-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 100,
        'total' => 100,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
        'end_date' => Carbon::today()->addDays(2)->toDateString(),
    ]);

    $later = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => 'approved',
        'number' => 'LOC-LATE-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 100,
        'total' => 100,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
        'end_date' => Carbon::today()->addDays(20)->toDateString(),
    ]);

    $agent = Agent::query()->create([
        'name' => 'Locação fim',
        'instructions' => 'x',
        'autonomy' => AgentAutonomy::Observe,
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Aviso fim',
        'flow_graph' => ['nodes' => [], 'edges' => []],
        'trigger_config' => ['daily_at' => '08:00'],
        'filter_config' => ['rental_ending_days' => 3],
    ]);

    expect($filter->passes($automation, $endingSoon))->toBeTrue()
        ->and($filter->passes($automation, $later))->toBeFalse();
});

it('dispara jobs por locação na agenda com preset de término', function () {
    Queue::fake();

    $branch = Branch::query()->first();
    $warehouseId = Warehouse::query()->value('id');

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'status' => 'approved',
        'number' => 'LOC-SWEEP-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 50,
        'total' => 50,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouseId,
        'end_date' => Carbon::today()->addDays(1)->toDateString(),
    ]);

    $agent = catalogAgentForTest('locacao-fim', [
        'instructions' => 'x',
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Aviso fim de locação',
        'enabled' => true,
        'trigger_config' => ['daily_at' => '08:00'],
        'filter_config' => ['rental_ending_days' => 3],
        'flow_graph' => ['nodes' => [], 'edges' => []],
        'last_triggered_at' => Carbon::now()->subDay(),
    ]);

    Carbon::setTestNow(Carbon::today()->setTime(8, 1));

    app(AgentIntervalTickService::class)->tick();

    Queue::assertPushed(ExecuteAgentWorkflowJob::class, function (ExecuteAgentWorkflowJob $job) use ($automation) {
        return $job->automationId === (string) $automation->id
            && $job->commercialDocumentId !== null
            && $job->triggerKind === 'schedule';
    });

    Carbon::setTestNow();
});
