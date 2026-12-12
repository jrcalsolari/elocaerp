<?php

declare(strict_types=1);

use App\Enums\AutomationSkipReason;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\AgentRun;
use App\Services\Automation\AgentCatalogInstaller;
use App\Services\Automation\AgentWorkflowRunner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Helpers/AutomationTestHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
});

function auditFlowWithAgentSteps(Agent $agent): AgentAutomation
{
    $flow = $agent->automations()->firstOrFail();
    $flow->update([
        'enabled' => true,
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Quando'],
                ['id' => 'if-1', 'type' => 'if', 'label' => 'Se'],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente', 'agent_id' => $agent->id],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'if-1'],
                ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'yes'],
            ],
        ],
        'filter_config' => [
            'scope' => 'commercial_document',
            'match' => 'all',
            'preset' => 'missing_required_field',
        ],
    ]);

    return $flow->fresh();
}

it('registra skip quando o fluxo está desligado', function () {
    $agent = Agent::query()->where('catalog_key', 'resumo-manha')->firstOrFail();
    $flow = $agent->automations()->firstOrFail();
    $flow->update(['enabled' => false]);

    $result = app(AgentWorkflowRunner::class)->dispatch($flow, 'schedule');

    expect($result)->toBeNull();

    $skip = AgentRun::query()->where('agent_automation_id', $flow->id)->latest()->first();
    expect($skip)->not->toBeNull();
    expect($skip->status)->toBe('skipped');
    expect($skip->skip_reason)->toBe(AutomationSkipReason::FlowDisabled->value);
});

it('registra skip quando a condição falha sem ramo de ação', function () {
    $flow = createAuditTestFlow();
    $flow->update([
        'enabled' => true,
        'filter_config' => [
            'mode' => 'tql',
            'scope' => 'commercial_document',
            'tql' => 'number = "0"',
        ],
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Quando'],
                ['id' => 'if-1', 'type' => 'if', 'label' => 'Se'],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente', 'agent_id' => $flow->agent_id],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'if-1'],
                ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'yes'],
            ],
        ],
    ]);

    $result = app(AgentWorkflowRunner::class)->dispatch($flow->fresh(), 'schedule');

    expect($result)->toBeNull();

    $skip = AgentRun::query()
        ->where('agent_automation_id', $flow->id)
        ->where('status', 'skipped')
        ->where('skip_reason', AutomationSkipReason::ConditionNotMet->value)
        ->latest()
        ->first();
    expect($skip)->not->toBeNull();
    expect($skip->evaluation_meta['condition_passed'] ?? null)->toBeFalse();
});

it('registra skip em disparo duplicado por idempotência', function () {
    $flow = createAuditTestFlow();
    $flow->update([
        'enabled' => true,
        'filter_config' => null,
    ]);

    $context = ['schedule_key' => 'pest-dup-'.Str::uuid()];

    $first = app(AgentWorkflowRunner::class)->dispatch($flow->fresh(), 'schedule', null, $context);
    expect($first)->not->toBeNull();
    expect($first->status)->toBe('completed');

    $second = app(AgentWorkflowRunner::class)->dispatch($flow->fresh(), 'schedule', null, $context);
    expect($second)->toBeNull();

    expect(
        AgentRun::query()
            ->where('agent_automation_id', $flow->id)
            ->where('skip_reason', AutomationSkipReason::DuplicateIdempotency->value)
            ->exists()
    )->toBeTrue();
});

it('expõe auditoria na central com filtros de data', function () {
    $agent = Agent::query()->firstOrFail();
    $automation = $agent->automations()->first();

    $from = now()->subDays(7)->toDateString();
    $to = now()->toDateString();

    $summary = 'Auditoria pest visível '.Str::uuid();

    AgentRun::query()->create([
        'agent_id' => $agent->id,
        'agent_automation_id' => $automation?->id,
        'trigger_kind' => 'schedule',
        'status' => 'completed',
        'summary' => $summary,
        'steps_log' => ['ok'],
        'idempotency_key' => 'pest-audit-'.Str::uuid(),
        'started_at' => now(),
        'finished_at' => now(),
    ]);

    $response = $this->get(route('automation.agents.index', [
        'audit_from' => $from,
        'audit_to' => $to,
        'audit_flow' => $automation?->id,
        'audit_q' => $summary,
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Automation/Agents/Index')
        ->where('automationAudit.filters.audit_from', $from)
        ->where('automationAudit.rows.0.summary', $summary)
    );
});
