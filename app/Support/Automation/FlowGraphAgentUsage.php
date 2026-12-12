<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Models\AgentAutomation;

final class FlowGraphAgentUsage
{
    /**
     * @return array<string, list<array{id: string, name: string, enabled: bool, is_primary: bool}>>
     */
    public static function indexByAgent(): array
    {
        $map = [];

        AgentAutomation::query()
            ->orderBy('name')
            ->get(['id', 'name', 'enabled', 'agent_id', 'flow_graph'])
            ->each(function (AgentAutomation $automation) use (&$map): void {
                foreach (self::agentIdsForAutomation($automation) as $agentId) {
                    if (! isset($map[$agentId])) {
                        $map[$agentId] = [];
                    }

                    $exists = collect($map[$agentId])->contains('id', $automation->id);
                    if ($exists) {
                        continue;
                    }

                    $map[$agentId][] = [
                        'id' => $automation->id,
                        'name' => $automation->name,
                        'enabled' => (bool) $automation->enabled,
                        'is_primary' => $automation->agent_id === $agentId,
                    ];
                }
            });

        return $map;
    }

    /**
     * @return list<array{id: string, name: string, enabled: bool, is_primary: bool}>
     */
    public static function flowsUsingAgent(string $agentId): array
    {
        return self::indexByAgent()[$agentId] ?? [];
    }

    public static function countFlowsUsingAgent(string $agentId): int
    {
        return count(self::flowsUsingAgent($agentId));
    }

    public static function anyEnabledFlowUsingAgent(string $agentId): bool
    {
        foreach (self::flowsUsingAgent($agentId) as $flow) {
            if ($flow['enabled']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function agentIdsForAutomation(AgentAutomation $automation): array
    {
        $ids = [];

        if (filled($automation->agent_id)) {
            $ids[] = (string) $automation->agent_id;
        }

        foreach (self::agentIdsInGraph($automation->flow_graph ?? []) as $graphAgentId) {
            $ids[] = $graphAgentId;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, mixed>  $flowGraph
     * @return list<string>
     */
    private static function agentIdsInGraph(array $flowGraph): array
    {
        $nodes = is_array($flowGraph['nodes'] ?? null) ? $flowGraph['nodes'] : [];
        $ids = [];

        foreach ($nodes as $node) {
            if (! is_array($node) || ($node['type'] ?? '') !== 'agent') {
                continue;
            }

            $agentId = (string) ($node['agent_id'] ?? '');
            if ($agentId !== '') {
                $ids[] = $agentId;
            }
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $flowGraph
     */
    public static function graphReferencesAgent(array $flowGraph, string $agentId): bool
    {
        return in_array($agentId, self::agentIdsInGraph($flowGraph), true);
    }
}
