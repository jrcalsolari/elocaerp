<?php

declare(strict_types=1);

use App\Models\Agent;
use App\Models\AgentAutomation;
use Illuminate\Support\Str;

function createAuditTestFlow(?Agent $agent = null): AgentAutomation
{
    $agent ??= Agent::query()->where('catalog_key', 'resumo-manha')->firstOrFail();

    return AgentAutomation::query()->create([
        'name' => 'Fluxo auditoria '.Str::uuid(),
        'agent_id' => $agent->id,
        'enabled' => true,
        'trigger_config' => [
            'events' => [],
            'schedule' => ['mode' => 'simple', 'poll_minutes' => null, 'daily_times' => [], 'weekly' => null],
        ],
        'flow_graph' => [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Quando'],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Agente', 'agent_id' => $agent->id],
            ],
            'edges' => [['from' => 'when-1', 'to' => 'agent-1']],
        ],
        'filter_config' => null,
    ]);
}
