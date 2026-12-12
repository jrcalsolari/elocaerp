<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Models\AutomationFilterShortcut;

final class FlowGraphNormalizer
{
    /**
     * @param  array<string, mixed>  $flowGraph
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>}
     */
    public static function normalize(array $flowGraph, ?string $flowId = null): array
    {
        unset($flowId);
        $nodes = is_array($flowGraph['nodes'] ?? null) ? $flowGraph['nodes'] : [];
        $edges = is_array($flowGraph['edges'] ?? null) ? $flowGraph['edges'] : [];

        $normalizedNodes = [];

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $id = (string) ($node['id'] ?? '');
            $type = (string) ($node['type'] ?? 'agent');

            if ($id === '' || ! in_array($type, FlowGraphValidator::NODE_TYPES, true)) {
                continue;
            }

            $entry = [
                'id' => $id,
                'type' => $type,
                'label' => (string) ($node['label'] ?? self::defaultLabel($type)),
            ];

            $position = is_array($node['position'] ?? null) ? $node['position'] : null;
            if ($position !== null && isset($position['x'], $position['y'])) {
                $entry['position'] = [
                    'x' => (float) $position['x'],
                    'y' => (float) $position['y'],
                ];
            }

            if ($type === 'agent' && filled($node['agent_id'] ?? null)) {
                $entry['agent_id'] = (string) $node['agent_id'];
            }

            if ($type === 'flow' && filled($node['target_flow_id'] ?? null)) {
                $entry['target_flow_id'] = (string) $node['target_flow_id'];
            }

            if ($type === 'connection') {
                if (filled($node['connection_action_id'] ?? null)) {
                    $entry['connection_action_id'] = (string) $node['connection_action_id'];
                }
                if (is_array($node['capture'] ?? null)) {
                    $entry['capture'] = self::normalizeCaptureList($node['capture']);
                }
                if (is_array($node['success_criteria'] ?? null)) {
                    $entry['success_criteria'] = array_values($node['success_criteria']);
                }
            }

            if ($type === 'if') {
                if (is_array($node['filter'] ?? null)) {
                    $entry['filter'] = self::normalizeFilter($node['filter']);
                }
                if (is_array($node['condition'] ?? null)) {
                    $entry['condition'] = self::normalizeCondition($node['condition']);
                }
            }

            if ($type === 'notify' && is_array($node['notify'] ?? null)) {
                $entry['notify'] = self::normalizeNotify($node['notify']);
            }

            $normalizedNodes[] = $entry;
        }

        $ids = array_column($normalizedNodes, 'id');
        $idSet = array_fill_keys($ids, true);

        $normalizedEdges = [];
        foreach ($edges as $edge) {
            if (! is_array($edge)) {
                continue;
            }
            $from = (string) ($edge['from'] ?? '');
            $to = (string) ($edge['to'] ?? '');

            if ($from !== '' && $to !== '' && isset($idSet[$from]) && isset($idSet[$to])) {
                $edgeEntry = ['from' => $from, 'to' => $to];
                $branch = (string) ($edge['branch'] ?? '');
                if (in_array($branch, ['yes', 'no'], true)) {
                    $edgeEntry['branch'] = $branch;
                }
                $normalizedEdges[] = $edgeEntry;
            }
        }

        if ($normalizedEdges === [] && count($normalizedNodes) >= 2) {
            for ($i = 0; $i < count($normalizedNodes) - 1; $i++) {
                $normalizedEdges[] = [
                    'from' => $normalizedNodes[$i]['id'],
                    'to' => $normalizedNodes[$i + 1]['id'],
                ];
            }
        }

        return ['nodes' => $normalizedNodes, 'edges' => $normalizedEdges];
    }

    /**
     * @param  array<string, mixed>  $nodes
     * @return list<array<string, mixed>>
     */
    public static function orderedNodes(array $flowGraph): array
    {
        $normalized = self::normalize($flowGraph);
        $nodesById = [];
        foreach ($normalized['nodes'] as $node) {
            $nodesById[$node['id']] = $node;
        }

        $outgoing = [];
        foreach ($normalized['edges'] as $edge) {
            $outgoing[$edge['from']][] = $edge['to'];
        }

        $start = null;
        foreach ($normalized['nodes'] as $node) {
            if ($node['type'] === 'when') {
                $start = $node['id'];
                break;
            }
        }

        if ($start === null) {
            return $normalized['nodes'];
        }

        $order = [];
        $visited = [];
        $queue = [$start];

        while ($queue !== []) {
            $current = array_shift($queue);
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;
            if (isset($nodesById[$current])) {
                $order[] = $nodesById[$current];
            }
            foreach ($outgoing[$current] ?? [] as $next) {
                if (! isset($visited[$next])) {
                    $queue[] = $next;
                }
            }
        }

        foreach ($normalized['nodes'] as $node) {
            if (! isset($visited[$node['id']])) {
                $order[] = $node;
            }
        }

        return $order;
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    public static function filterConfigFromGraph(array $flowGraph): ?array
    {
        foreach (self::orderedNodes($flowGraph) as $node) {
            if (($node['type'] ?? '') !== 'if') {
                continue;
            }

            $condition = is_array($node['condition'] ?? null) ? $node['condition'] : [];
            $shortcutId = (string) ($condition['shortcut_id'] ?? '');
            if ($shortcutId !== '') {
                $shortcut = AutomationFilterShortcut::query()->find($shortcutId);
                if ($shortcut !== null) {
                    return $shortcut->toFilterConfig();
                }
            }

            $tql = trim((string) ($condition['tql'] ?? ''));
            $conditionMode = (string) ($condition['mode'] ?? '');

            if ($conditionMode === 'api' || $conditionMode === 'composite') {
                return self::normalizeCondition($condition);
            }

            if ($tql !== '' && in_array($conditionMode, ['visual', 'advanced', 'tql'], true)) {
                $scope = (string) ($condition['scope'] ?? 'commercial_document');
                if (! AutomationFilterScopeRegistry::isValid($scope)) {
                    $scope = 'commercial_document';
                }

                return [
                    'mode' => 'tql',
                    'tql' => $tql,
                    'scope' => $scope,
                ];
            }

            $filter = is_array($node['filter'] ?? null) ? $node['filter'] : [];
            $normalized = self::normalizeFilter($filter);

            if ($normalized !== []) {
                $presetMatch = (string) ($condition['preset_match'] ?? 'any');
                $presetMatch = $presetMatch === 'all' ? 'all' : 'any';

                return array_merge(['mode' => 'preset', 'preset_match' => $presetMatch], $normalized);
            }

            return null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $condition
     * @return array{mode: string, tql: string, scope: string}
     */
    private static function normalizeCondition(array $condition): array
    {
        $mode = (string) ($condition['mode'] ?? 'visual');
        if (! in_array($mode, ['preset', 'visual', 'advanced', 'tql', 'api', 'composite'], true)) {
            $mode = 'visual';
        }

        $presetMatch = (string) ($condition['preset_match'] ?? 'any');

        $shortcutId = trim((string) ($condition['shortcut_id'] ?? ''));
        $shortcutId = $shortcutId !== '' && strlen($shortcutId) <= 36 ? $shortcutId : '';

        $normalized = [
            'mode' => $mode,
            'tql' => mb_substr(trim((string) ($condition['tql'] ?? '')), 0, 2000),
            'scope' => (string) ($condition['scope'] ?? 'commercial_document'),
            'preset_match' => $presetMatch === 'all' ? 'all' : 'any',
            'shortcut_id' => $shortcutId !== '' ? $shortcutId : null,
        ];

        if ($mode === 'api') {
            $normalized['connection_action_id'] = filled($condition['connection_action_id'] ?? null)
                ? (string) $condition['connection_action_id']
                : null;
            $normalized['assertions'] = is_array($condition['assertions'] ?? null)
                ? array_values($condition['assertions'])
                : [];
            $normalized['on_error'] = in_array($condition['on_error'] ?? 'branch_no', ['fail', 'skip_flow', 'branch_no'], true)
                ? $condition['on_error']
                : 'branch_no';
        }

        if ($mode === 'composite') {
            $normalized['match'] = ($condition['match'] ?? 'any') === 'all' ? 'all' : 'any';
            $parts = is_array($condition['parts'] ?? null) ? $condition['parts'] : [];
            $normalized['parts'] = array_map(
                static fn (array $part) => self::normalizeCondition($part),
                array_filter($parts, is_array(...)),
            );
        }

        return $normalized;
    }

    /**
     * @param  list<array<string, mixed>>  $capture
     * @return list<array{alias: string, path: string}>
     */
    private static function normalizeCaptureList(array $capture): array
    {
        $out = [];
        foreach ($capture as $row) {
            if (! is_array($row)) {
                continue;
            }
            $alias = trim((string) ($row['alias'] ?? ''));
            $path = trim((string) ($row['path'] ?? ''));
            if ($alias !== '' && $path !== '') {
                $out[] = ['alias' => mb_substr($alias, 0, 80), 'path' => mb_substr($path, 0, 200)];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    private static function normalizeFilter(array $filter): array
    {
        $out = [];

        if (! empty($filter['missing_data'])) {
            $out['missing_data'] = true;
        }
        if (! empty($filter['unassigned_ticket'])) {
            $out['unassigned_ticket'] = true;
        }
        if (! empty($filter['financial_overdue'])) {
            $out['financial_overdue'] = true;
        }
        if (isset($filter['rental_ending_days']) && $filter['rental_ending_days'] !== '') {
            $days = (int) $filter['rental_ending_days'];
            if ($days > 0 && $days <= 90) {
                $out['rental_ending_days'] = $days;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $notify
     * @return array<string, mixed>
     */
    private static function normalizeNotify(array $notify): array
    {
        $audience = (string) ($notify['audience'] ?? 'owner');
        $allowed = ['owner', 'team', 'fiscal', 'commercial'];

        return [
            'audience' => in_array($audience, $allowed, true) ? $audience : 'owner',
            'message' => mb_substr(trim((string) ($notify['message'] ?? '')), 0, 500),
        ];
    }

    private static function defaultLabel(string $type): string
    {
        return match ($type) {
            'when' => 'Gatilho',
            'if' => 'Condição',
            'agent' => 'Executar agente',
            'connection' => 'Chamar API',
            'notify' => 'Avisar time',
            'flow' => 'Subfluxo',
            default => 'Bloco',
        };
    }
}
