<?php

declare(strict_types=1);

use App\Models\AgentAutomation;
use App\Models\AgentRun;
use App\Services\Automation\AgentCatalogInstaller;
use App\Services\Automation\AgentIntervalTickService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();
    config(['automation.sync_manual_runs' => true]);
});

it('disparo HTTP executar agora conclui com mensagem de execução concluída', function () {
    $flow = AgentAutomation::query()
        ->whereHas('agent', fn ($query) => $query->where('catalog_key', 'chamado-sem-atualizacao'))
        ->firstOrFail();

    $this->from(route('automation.agents.index'))
        ->post(route('automation.flows.run', $flow))
        ->assertRedirect()
        ->assertSessionHas('success', 'Execução concluída. O agendamento não foi alterado.')
        ->assertSessionHas('automation_agents_tab', 'flows')
        ->assertSessionHas('automation_flow_id', $flow->id);

    expect(AgentRun::query()->where('agent_automation_id', $flow->id)->where('trigger_kind', 'manual')->exists())->toBeTrue();
});

it('compartilha syncManualRuns e automation_flow_id no Inertia após executar agora', function () {
    $flow = AgentAutomation::query()
        ->whereHas('agent', fn ($query) => $query->where('catalog_key', 'chamado-sem-atualizacao'))
        ->firstOrFail();

    $this->get(route('automation.agents.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('automationWorkspace.syncManualRuns', true)
        );

    $this->from(route('automation.agents.index'))
        ->post(route('automation.flows.run', $flow))
        ->assertRedirect();

    $this->get(route('automation.agents.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('flash.automation_flow_id', $flow->id)
            ->where('flash.automation_agents_tab', 'flows')
        );
});

it('executar agora conclui varredura Observe e grava resumo no diário', function () {
    $flow = AgentAutomation::query()
        ->whereHas('agent', fn ($query) => $query->where('catalog_key', 'chamado-sem-atualizacao'))
        ->firstOrFail();

    app(AgentIntervalTickService::class)->runNow($flow);

    $run = AgentRun::query()
        ->where('agent_automation_id', $flow->id)
        ->latest('created_at')
        ->first();

    expect($run)->not->toBeNull()
        ->and($run->trigger_kind)->toBe('manual')
        ->and($run->status)->toBe('completed')
        ->and($run->summary)->not->toBe('')
        ->and($run->summary)->not->toMatch('/não foi possível identificar/i');
});
