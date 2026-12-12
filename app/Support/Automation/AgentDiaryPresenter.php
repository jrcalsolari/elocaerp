<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Models\Agent;
use App\Models\AgentRun;

final class AgentDiaryPresenter
{
    /**
     * @return array{
     *     agent: array{id: string, name: string, catalog_key: ?string},
     *     runs: list<array<string, mixed>>
     * }|null
     */
    public static function forAgentId(?string $agentId, int $limit = 50): ?array
    {
        if (! filled($agentId)) {
            return null;
        }

        $agent = Agent::query()->find($agentId);
        if ($agent === null) {
            return null;
        }

        return self::forAgent($agent, $limit);
    }

    /**
     * @return array{
     *     agent: array{id: string, name: string, catalog_key: ?string},
     *     runs: list<array<string, mixed>>
     * }
     */
    public static function forAgent(Agent $agent, int $limit = 50): array
    {
        $runs = AgentRun::query()
            ->with(['automation:id,name,agent_id'])
            ->where(function ($query) use ($agent) {
                $query->where('agent_id', $agent->id)
                    ->orWhereHas('automation', fn ($automation) => $automation->where('agent_id', $agent->id));
            })
            ->orderByDesc('started_at')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(fn (AgentRun $run) => AutomationRunSerializer::serialize($run, false));

        return [
            'agent' => [
                'id' => $agent->id,
                'name' => $agent->name,
                'catalog_key' => $agent->catalog_key,
            ],
            'runs' => $runs->all(),
        ];
    }
}
