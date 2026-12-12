<?php

declare(strict_types=1);

namespace App\Support\Automation;

final class FlowGraphWalker
{
    /**
     * Ordem de execução dos blocos acionáveis (agente, conexão, aviso) conforme o ramo da condição.
     *
     * @param  array<string, mixed>  $flowGraph
     * @return list<array<string, mixed>>
     */
    public static function stepsForCondition(array $flowGraph, bool $conditionPassed): array
    {
        $graph = FlowGraphNormalizer::normalize($flowGraph);
        $nodesById = [];
        foreach ($graph['nodes'] as $node) {
            $nodesById[$node['id']] = $node;
        }

        $when = null;
        foreach ($graph['nodes'] as $node) {
            if (($node['type'] ?? '') === 'when') {
                $when = $node;
                break;
            }
        }

        if ($when === null) {
            return self::actionableOnly($graph['nodes']);
        }

        /** @var array<string, list<array{from: string, to: string, branch?: string}>> $edgesByFrom */
        $edgesByFrom = [];
        foreach ($graph['edges'] as $edge) {
            $from = (string) ($edge['from'] ?? '');
            if ($from === '') {
                continue;
            }
            $edgesByFrom[$from][] = [
                'from' => $from,
                'to' => (string) ($edge['to'] ?? ''),
                'branch' => isset($edge['branch']) ? (string) $edge['branch'] : null,
            ];
        }

        $steps = [];
        $visited = [];
        $queue = [$when['id']];

        while ($queue !== []) {
            $currentId = array_shift($queue);
            if ($currentId === '' || isset($visited[$currentId])) {
                continue;
            }
            $visited[$currentId] = true;

            $node = $nodesById[$currentId] ?? null;
            if ($node === null) {
                continue;
            }

            if (in_array($node['type'] ?? '', ['agent', 'connection', 'notify', 'flow'], true)) {
                $steps[] = $node;
            }

            foreach ($edgesByFrom[$currentId] ?? [] as $edge) {
                if ($edge['to'] === '' || ! self::edgeAllowed($node, $edge, $conditionPassed)) {
                    continue;
                }
                if (! isset($visited[$edge['to']])) {
                    $queue[] = $edge['to'];
                }
            }
        }

        return $steps;
    }

    public static function shouldRunAgent(array $flowGraph, bool $conditionPassed): bool
    {
        foreach (self::stepsForCondition($flowGraph, $conditionPassed) as $node) {
            if (($node['type'] ?? '') === 'agent') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private static function actionableOnly(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $node) {
            if (in_array($node['type'] ?? '', ['agent', 'connection', 'notify', 'flow'], true)) {
                $out[] = $node;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $fromNode
     * @param  array{from: string, to: string, branch?: string|null}  $edge
     */
    private static function edgeAllowed(array $fromNode, array $edge, bool $conditionPassed): bool
    {
        $branch = $edge['branch'] ?? 'yes';
        if (! in_array($branch, ['yes', 'no'], true)) {
            $branch = 'yes';
        }

        if (($fromNode['type'] ?? '') === 'if') {
            return $conditionPassed ? $branch === 'yes' : $branch === 'no';
        }

        return $branch !== 'no';
    }
}
