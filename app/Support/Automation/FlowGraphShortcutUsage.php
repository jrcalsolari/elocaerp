<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Models\AgentAutomation;

final class FlowGraphShortcutUsage
{
    /**
     * @return list<array{id: string, name: string, agent_name: string}>
     */
    public static function flowsUsingShortcut(string $shortcutId): array
    {
        $matches = [];

        AgentAutomation::query()
            ->with('agent:id,name')
            ->get(['id', 'agent_id', 'name', 'flow_graph'])
            ->each(function (AgentAutomation $automation) use ($shortcutId, &$matches): void {
                if (! self::graphReferencesShortcut($automation->flow_graph ?? [], $shortcutId)) {
                    return;
                }

                $matches[] = [
                    'id' => $automation->id,
                    'name' => $automation->name,
                    'agent_name' => $automation->agent?->name ?? 'Agente',
                ];
            });

        return $matches;
    }

    /**
     * @param  array<string, mixed>  $flowGraph
     */
    public static function graphReferencesShortcut(array $flowGraph, string $shortcutId): bool
    {
        $nodes = is_array($flowGraph['nodes'] ?? null) ? $flowGraph['nodes'] : [];

        foreach ($nodes as $node) {
            if (! is_array($node) || ($node['type'] ?? '') !== 'if') {
                continue;
            }

            $condition = is_array($node['condition'] ?? null) ? $node['condition'] : [];
            if ((string) ($condition['shortcut_id'] ?? '') === $shortcutId) {
                return true;
            }
        }

        return false;
    }
}
