<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Models\AgentAutomation;

final class FlowGraphCycleDetector
{
    /**
     * @param  array<string, mixed>  $flowGraph
     * @param  string|null  $selfFlowId  Id do fluxo sendo editado (nó flow não pode apontar para si)
     * @return list<string> mensagens de erro
     */
    public static function detect(array $flowGraph, ?string $selfFlowId = null): array
    {
        $errors = [];
        $normalized = FlowGraphNormalizer::normalize($flowGraph);
        $targets = [];

        foreach ($normalized['nodes'] as $node) {
            if (($node['type'] ?? '') !== 'flow') {
                continue;
            }

            $target = (string) ($node['target_flow_id'] ?? '');
            if ($target === '') {
                $errors[] = 'Bloco Subfluxo precisa escolher qual fluxo chamar.';

                continue;
            }

            if ($selfFlowId !== null && $target === $selfFlowId) {
                $errors[] = 'Um fluxo não pode chamar a si mesmo.';
            }

            $targets[] = $target;
        }

        if ($selfFlowId === null) {
            return $errors;
        }

        $cycle = self::wouldCreateCycle($selfFlowId, $targets);
        if ($cycle !== null) {
            $errors[] = "Chamada circular entre fluxos detectada: {$cycle}.";
        }

        return $errors;
    }

    /**
     * @param  list<string>  $directTargets
     */
    private static function wouldCreateCycle(string $startFlowId, array $directTargets): ?string
    {
        $adjacency = self::buildGlobalAdjacency();
        foreach ($directTargets as $target) {
            if (! isset($adjacency[$startFlowId])) {
                $adjacency[$startFlowId] = [];
            }
            $adjacency[$startFlowId][] = $target;
        }

        $visited = [];
        $stack = [];

        $dfs = function (string $node) use (&$dfs, &$visited, &$stack, $adjacency): ?string {
            if (in_array($node, $stack, true)) {
                return implode(' → ', [...$stack, $node]);
            }
            if (isset($visited[$node])) {
                return null;
            }
            $visited[$node] = true;
            $stack[] = $node;

            foreach ($adjacency[$node] ?? [] as $next) {
                $hit = $dfs($next);
                if ($hit !== null) {
                    return $hit;
                }
            }

            array_pop($stack);

            return null;
        };

        return $dfs($startFlowId);
    }

    /**
     * @return array<string, list<string>>
     */
    private static function buildGlobalAdjacency(): array
    {
        $adjacency = [];

        AgentAutomation::query()
            ->get(['id', 'flow_graph'])
            ->each(function (AgentAutomation $automation) use (&$adjacency): void {
                $flowId = (string) $automation->id;
                $adjacency[$flowId] = [];

                $nodes = is_array($automation->flow_graph['nodes'] ?? null)
                    ? $automation->flow_graph['nodes']
                    : [];

                foreach ($nodes as $node) {
                    if (! is_array($node) || ($node['type'] ?? '') !== 'flow') {
                        continue;
                    }
                    $target = (string) ($node['target_flow_id'] ?? '');
                    if ($target !== '') {
                        $adjacency[$flowId][] = $target;
                    }
                }
            });

        return $adjacency;
    }
}
