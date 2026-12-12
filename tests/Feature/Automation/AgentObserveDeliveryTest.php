<?php

declare(strict_types=1);

use App\Enums\AgentAutonomy;
use App\Mail\AutomationAgentSummaryMail;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Automation\AgentCatalogInstaller;
use App\Services\Automation\AgentWorkflowRunner;
use App\Services\Automation\AutomationAgentObserveDeliveryService;
use App\Services\Automation\AutomationFlowNotificationService;
use App\Services\Organization\TenantNotificationSettingService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TenantRolesSeeder;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    app(TenantRolesSeeder::class)->seedForTenant('demo');
    actingAsTenantUser();
    app(AgentCatalogInstaller::class)->installMissing();

    app(TenantNotificationSettingService::class)->sync([
        'channels' => [
            'automation.agent.delivery' => ['in_app' => true, 'email' => true],
            'automation.notify.team' => ['in_app' => true, 'email' => false],
        ],
    ]);
});

function enabledObserveFlow(Agent $agent): AgentAutomation
{
    $agent->update([
        'enabled' => true,
        'autonomy' => AgentAutonomy::Observe,
        'observe_delivery' => [
            'enabled' => true,
            'audience' => 'team',
            'channels' => ['in_app', 'email'],
        ],
    ]);

    $automation = $agent->automations()->firstOrFail();
    $flowGraph = is_array($automation->flow_graph) ? $automation->flow_graph : [];
    foreach ($flowGraph['nodes'] ?? [] as $index => $node) {
        if (($node['type'] ?? '') === 'agent') {
            $flowGraph['nodes'][$index]['agent_id'] = $agent->id;
        }
    }

    $automation->update([
        'enabled' => true,
        'flow_graph' => $flowGraph,
    ]);

    return $automation->fresh();
}

it('instala resumo da manhã com entrega de resumo padrão', function (): void {
    $agent = Agent::query()->where('catalog_key', 'resumo-manha')->first();
    expect($agent)->not->toBeNull();
    expect($agent->observe_delivery)->toMatchArray([
        'enabled' => true,
        'audience' => 'team',
        'channels' => ['in_app', 'email'],
    ]);
});

it('entrega resumo in-app e e-mail após executar agente observe', function (): void {
    Mail::fake();

    $agent = Agent::query()->where('catalog_key', 'resumo-manha')->firstOrFail();
    $automation = enabledObserveFlow($agent);

    $run = app(AgentWorkflowRunner::class)->dispatch($automation, 'schedule');

    expect($run)->not->toBeNull();
    expect($run->status)->toBe('completed');
    expect($run->summary)->not->toBe('');

    $admin = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();

    $notification = UserNotification::query()
        ->where('tenant_member_id', $admin->id)
        ->where('event_key', AutomationAgentObserveDeliveryService::EVENT_KEY)
        ->latest('created_at')
        ->first();

    expect($notification)->not->toBeNull()
        ->and($notification->url)->toContain('diary_agent='.$agent->id);

    Mail::assertQueued(AutomationAgentSummaryMail::class, function (AutomationAgentSummaryMail $mail) use ($admin) {
        return $mail->hasTo($admin->email);
    });
});

it('envia e-mail quando o cargo pede o canal mesmo com a matriz do tenant desligada', function (): void {
    Mail::fake();

    app(TenantNotificationSettingService::class)->sync([
        'channels' => [
            'automation.agent.delivery' => ['in_app' => true, 'email' => false],
        ],
    ]);

    $agent = Agent::query()->where('catalog_key', 'resumo-manha')->firstOrFail();
    $automation = enabledObserveFlow($agent);

    app(AgentWorkflowRunner::class)->dispatch($automation, 'schedule');

    $admin = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();

    Mail::assertQueued(AutomationAgentSummaryMail::class, function (AutomationAgentSummaryMail $mail) use ($admin) {
        return $mail->hasTo($admin->email);
    });
});

it('não entrega resumo quando autonomia não é observe', function (): void {
    Mail::fake();

    $agent = Agent::query()->where('catalog_key', 'resumo-manha')->firstOrFail();
    $agent->update([
        'enabled' => true,
        'autonomy' => AgentAutonomy::Fix,
        'observe_delivery' => [
            'enabled' => true,
            'audience' => 'team',
            'channels' => ['in_app', 'email'],
        ],
    ]);

    $automation = enabledObserveFlow($agent);
    $agent->update(['autonomy' => AgentAutonomy::Fix]);

    $notificationsBefore = UserNotification::query()
        ->where('event_key', AutomationAgentObserveDeliveryService::EVENT_KEY)
        ->count();

    app(AgentWorkflowRunner::class)->dispatch($automation->fresh(), 'schedule');

    expect(UserNotification::query()
        ->where('event_key', AutomationAgentObserveDeliveryService::EVENT_KEY)
        ->count())->toBe($notificationsBefore);

    Mail::assertNothingQueued();
});

it('passo aviso do fluxo cria notificação automation.notify.team', function (): void {
    $agent = Agent::query()->where('catalog_key', 'resumo-manha')->firstOrFail();
    $agent->update(['enabled' => true]);

    app(AutomationFlowNotificationService::class)->dispatchFromFlowNode(
        $agent,
        ['audience' => 'team', 'message' => 'Teste de aviso'],
    );

    $admin = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();

    expect(UserNotification::query()
        ->where('tenant_member_id', $admin->id)
        ->where('event_key', 'automation.notify.team')
        ->exists())->toBeTrue();
});

it('ignora observe_delivery ao salvar agente com autonomia fix', function (): void {
    $agent = Agent::query()->create([
        'name' => 'Corretor',
        'instructions' => 'Corrigir.',
        'autonomy' => AgentAutonomy::Fix,
        'enabled' => false,
    ]);

    $this->put(route('automation.agents.update', $agent), [
        'autonomy' => 'fix',
        'observe_delivery' => [
            'enabled' => true,
            'audience' => 'team',
            'channels' => ['in_app'],
        ],
    ])->assertRedirect();

    expect($agent->fresh()->observe_delivery)->toBeNull();
});
