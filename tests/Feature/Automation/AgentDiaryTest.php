<?php

use App\Models\Agent;
use App\Models\AgentRun;
use App\Services\Automation\AgentCatalogInstaller;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
});

it('expõe diário do agente na central via diary_agent', function () {
    $agent = Agent::query()->firstOrFail();
    $automation = $agent->automations()->first();

    AgentRun::query()->create([
        'agent_id' => $agent->id,
        'agent_automation_id' => $automation?->id,
        'trigger_kind' => 'schedule',
        'status' => 'completed',
        'summary' => 'Resumo de teste do diário',
        'steps_log' => ['Passo um', 'Passo dois'],
        'idempotency_key' => 'pest-diary-'.Str::uuid(),
        'started_at' => now()->subMinute(),
        'finished_at' => now(),
    ]);

    $response = $this->get(route('automation.agents.index', ['diary_agent' => $agent->id]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Automation/Agents/Index')
        ->has('agentDiary.agent', fn ($agentProp) => $agentProp
            ->where('id', $agent->id)
            ->etc()
        )
        ->has('agentDiary.runs', 1)
        ->where('agentDiary.runs.0.summary', 'Resumo de teste do diário')
        ->where('agentDiary.runs.0.steps_log.0', 'Passo um')
    );
});

it('auditoria troca o detalhe quando o evento selecionado sai do filtro', function () {
    $agent = Agent::query()->firstOrFail();
    $automation = $agent->automations()->first();

    $skipped = AgentRun::query()->create([
        'agent_id' => $agent->id,
        'agent_automation_id' => $automation?->id,
        'trigger_kind' => 'schedule',
        'status' => 'skipped',
        'skip_reason' => 'flow_disabled',
        'summary' => 'Fluxo desligado na auditoria',
        'idempotency_key' => 'pest-audit-skipped-'.Str::uuid(),
        'started_at' => now()->subMinutes(5),
        'finished_at' => now()->subMinutes(5),
    ]);

    $failed = AgentRun::query()->create([
        'agent_id' => $agent->id,
        'agent_automation_id' => $automation?->id,
        'trigger_kind' => 'schedule',
        'status' => 'failed',
        'summary' => 'Falha visível na auditoria',
        'error_message' => 'falha de teste',
        'idempotency_key' => 'pest-audit-failed-'.Str::uuid(),
        'started_at' => now()->subMinutes(2),
        'finished_at' => now()->subMinutes(2),
    ]);

    $filtered = $this->get(route('automation.agents.index', [
        'audit_from' => now()->toDateString(),
        'audit_to' => now()->toDateString(),
        'audit_status' => ['failed'],
        'audit_run' => $skipped->id,
    ]));

    $filtered->assertOk();
    $filtered->assertInertia(fn ($page) => $page
        ->where('automationAudit.selected_run.id', $failed->id)
        ->where('automationAudit.selected_run.status', 'failed')
        ->where('automationAudit.filters.audit_run', $failed->id)
        ->where('automationAudit.rows.0.id', $failed->id)
    );

    $kept = $this->get(route('automation.agents.index', [
        'audit_from' => now()->toDateString(),
        'audit_to' => now()->toDateString(),
        'audit_status' => ['skipped'],
        'audit_run' => $skipped->id,
    ]));

    $kept->assertOk();
    $kept->assertInertia(fn ($page) => $page
        ->where('automationAudit.selected_run.id', $skipped->id)
        ->where('automationAudit.selected_run.status', 'skipped')
    );
});

it('ignora diary_agent inválido sem quebrar a central', function () {
    $response = $this->get(route('automation.agents.index', [
        'diary_agent' => '00000000-0000-0000-0000-000000000000',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Automation/Agents/Index')
        ->where('agentDiary', null)
    );
});

it('redireciona rota legada do diário para a central com modal', function () {
    $agent = Agent::query()->firstOrFail();

    $response = $this->get(route('automation.agents.diary', $agent));

    $response->assertRedirect(route('automation.agents.index', ['diary_agent' => $agent->id]));
});
