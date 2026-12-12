<?php

declare(strict_types=1);

use App\Enums\AutomationSkipReason;
use App\Enums\CommercialDocumentType;
use App\Jobs\Automation\ExecuteAgentWorkflowJob;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\AgentRun;
use App\Models\CommercialDocument;
use App\Services\Automation\AgentCatalogInstaller;
use App\Services\Automation\AgentWorkflowRunner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
});

it('enfileira a execução imediata sem alterar o agendamento nem ligar o fluxo', function () {
    config(['automation.sync_manual_runs' => false]);
    Queue::fake();

    $flow = AgentAutomation::query()->whereHas('agent', fn ($query) => $query->where('catalog_key', 'estoque-minimo'))->firstOrFail();
    $flow->update([
        'enabled' => false,
        'last_triggered_at' => null,
    ]);

    $this->from(route('automation.agents.index'))
        ->post(route('automation.flows.run', $flow))
        ->assertRedirect(route('automation.agents.index'))
        ->assertSessionHas('success', 'Execução iniciada. O agendamento não foi alterado.');

    $this->from(route('automation.agents.index'))
        ->post(route('automation.flows.run', $flow))
        ->assertRedirect(route('automation.agents.index'));

    Queue::assertPushed(ExecuteAgentWorkflowJob::class, 2);
    Queue::assertPushed(ExecuteAgentWorkflowJob::class, function (ExecuteAgentWorkflowJob $job) use ($flow): bool {
        return $job->automationId === (string) $flow->id
            && $job->triggerKind === 'manual'
            && is_string($job->context['schedule_key'] ?? null)
            && str_starts_with($job->context['schedule_key'], 'manual:');
    });

    $flow->refresh();
    expect($flow->enabled)->toBeFalse()
        ->and($flow->last_triggered_at)->toBeNull();
});

it('executa na hora um fluxo de documentos pendentes sem perder o tipo do disparo', function () {
    config(['automation.sync_manual_runs' => false]);
    Queue::fake();

    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'VEN-RUN-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $agent = Agent::query()->create([
        'name' => 'Conferente manual',
        'instructions' => 'Conferir a venda em aberto e apontar o que falta, sem alterar o documento.',
        'autonomy' => 'observe',
        'enabled' => false,
    ]);

    $flow = AgentAutomation::query()->create([
        'agent_id' => $agent->id,
        'name' => 'Vendas pendentes',
        'enabled' => false,
        'trigger_config' => ['events' => ['sale.created']],
        'flow_graph' => ['nodes' => [], 'edges' => []],
    ]);

    $this->from(route('automation.agents.index'))
        ->post(route('automation.flows.run', $flow))
        ->assertRedirect(route('automation.agents.index'));

    Queue::assertPushed(ExecuteAgentWorkflowJob::class, function (ExecuteAgentWorkflowJob $job) use ($flow, $sale): bool {
        return $job->automationId === (string) $flow->id
            && $job->triggerKind === 'manual'
            && $job->commercialDocumentId === (string) $sale->id;
    });
});

it('executa um fluxo desligado quando o disparo é manual', function () {
    $flow = AgentAutomation::query()->whereHas('agent', fn ($query) => $query->where('catalog_key', 'estoque-minimo'))->firstOrFail();
    $flow->update([
        'enabled' => false,
        'filter_config' => null,
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Quando'],
            ],
            'edges' => [],
        ],
    ]);

    $result = app(AgentWorkflowRunner::class)->dispatch($flow->fresh(), 'manual', null, [
        'schedule_key' => 'manual:pest-run-now',
    ]);

    expect($result)->toBeNull();

    $skip = AgentRun::query()->where('agent_automation_id', $flow->id)->latest()->first();
    expect($skip)->not->toBeNull()
        ->and($skip->trigger_kind)->toBe('manual')
        ->and($skip->status)->toBe('skipped')
        ->and($skip->skip_reason)->toBe(AutomationSkipReason::NoActionableSteps->value);
});
