<?php

declare(strict_types=1);

use App\Enums\AgentAutonomy;
use App\Jobs\Automation\ExecuteAgentWorkflowJob;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\FinancialTitle;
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

it('filtra título na varredura financeira por preset em risco', function () {
    $filter = app(AgentAutomationFilter::class);

    $overdue = FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'description' => 'Vencido',
        'amount' => 50,
        'due_date' => Carbon::today()->subDay()->toDateString(),
        'issue_date' => Carbon::today()->subDays(10)->toDateString(),
    ]);

    $future = FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'description' => 'Longe',
        'amount' => 50,
        'due_date' => Carbon::today()->addDays(30)->toDateString(),
        'issue_date' => Carbon::today()->toDateString(),
    ]);

    $agent = Agent::query()->create([
        'name' => 'Cobrador teste',
        'instructions' => 'x',
        'autonomy' => AgentAutonomy::Fix,
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Fluxo',
        'enabled' => true,
        'flow_graph' => ['nodes' => [], 'edges' => []],
        'trigger_config' => ['daily_at' => '08:00'],
        'filter_config' => ['financial_overdue' => true],
    ]);

    expect($filter->passes($automation, null, $overdue))->toBeTrue()
        ->and($filter->passes($automation, null, $future))->toBeFalse();
});

it('dispara jobs por título na agenda com preset títulos em risco', function () {
    Queue::fake();

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'description' => 'Vencido agenda',
        'amount' => 120,
        'due_date' => Carbon::today()->subDays(2)->toDateString(),
        'issue_date' => Carbon::today()->subDays(15)->toDateString(),
    ]);

    $agent = catalogAgentForTest('cobrador', [
        'autonomy' => AgentAutonomy::Fix,
        'instructions' => 'x',
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Cobrança diária',
        'enabled' => true,
        'trigger_config' => ['daily_at' => '08:00'],
        'filter_config' => ['financial_overdue' => true],
        'flow_graph' => ['nodes' => [], 'edges' => []],
        'last_triggered_at' => Carbon::now()->subDay(),
    ]);

    Carbon::setTestNow(Carbon::today()->setTime(8, 1));

    app(AgentIntervalTickService::class)->tick();

    Queue::assertPushed(ExecuteAgentWorkflowJob::class, function (ExecuteAgentWorkflowJob $job) use ($automation) {
        return $job->automationId === (string) $automation->id
            && $job->financialTitleId !== null
            && $job->triggerKind === 'schedule';
    });

    Carbon::setTestNow();
});

it('dispara agenda diária ainda após alguns minutos do horário configurado', function () {
    Queue::fake();

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'description' => 'Vencido agenda tardia',
        'amount' => 80,
        'due_date' => Carbon::today()->subDay()->toDateString(),
        'issue_date' => Carbon::today()->subDays(5)->toDateString(),
    ]);

    $agent = catalogAgentForTest('cobrador', [
        'autonomy' => AgentAutonomy::Fix,
        'instructions' => 'x',
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Cobrança diária tardia',
        'enabled' => true,
        'trigger_config' => ['daily_at' => '08:00'],
        'filter_config' => ['financial_overdue' => true],
        'flow_graph' => ['nodes' => [], 'edges' => []],
    ]);

    Carbon::setTestNow(Carbon::today()->setTime(8, 6));

    app(AgentIntervalTickService::class)->tick();

    Queue::assertPushed(ExecuteAgentWorkflowJob::class, fn (ExecuteAgentWorkflowJob $job) => $job->automationId === (string) $automation->id);

    Carbon::setTestNow();
});

it('dispara jobs por título quando filtro TQL é financeiro', function () {
    Queue::fake();

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'description' => 'A vencer',
        'amount' => 80,
        'due_date' => Carbon::today()->addDay()->toDateString(),
        'issue_date' => Carbon::today()->toDateString(),
    ]);

    $agent = Agent::query()->create([
        'name' => 'Agente financeiro',
        'instructions' => 'x',
        'autonomy' => AgentAutonomy::Observe,
        'enabled' => true,
    ]);

    $automation = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Fluxo financeiro',
        'enabled' => true,
        'trigger_config' => ['interval_minutes' => 15],
        'filter_config' => [
            'mode' => 'tql',
            'scope' => 'financial_title',
            'tql' => 'status = "open"',
        ],
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Quando'],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente'],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'agent-1'],
            ],
        ],
        'last_triggered_at' => Carbon::now()->subHours(2),
    ]);

    app(AgentIntervalTickService::class)->tick();

    Queue::assertPushed(ExecuteAgentWorkflowJob::class, function (ExecuteAgentWorkflowJob $job) use ($automation) {
        return $job->automationId === (string) $automation->id
            && $job->financialTitleId !== null;
    });
});
