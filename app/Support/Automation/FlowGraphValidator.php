<?php

declare(strict_types=1);

namespace App\Support\Automation;

use Illuminate\Validation\Validator;

final class FlowGraphValidator
{
    public const NODE_TYPES = ['when', 'if', 'agent', 'connection', 'notify', 'flow'];

    /** @var list<string> */
    public const EXECUTABLE_TYPES = ['agent', 'connection', 'notify', 'flow'];

    /**
     * @param  array<string, mixed>  $flowGraph
     */
    public static function validate(array $flowGraph, Validator $validator): void
    {
        $nodes = $flowGraph['nodes'] ?? [];
        $edges = $flowGraph['edges'] ?? [];

        if (! is_array($nodes) || ! is_array($edges)) {
            $validator->errors()->add('flow_graph', 'O fluxo precisa de nós e ligações.');

            return;
        }

        if ($nodes === []) {
            return;
        }

        $ids = [];
        $whenCount = 0;
        $executableCount = 0;

        foreach ($nodes as $index => $node) {
            if (! is_array($node)) {
                $validator->errors()->add('flow_graph', "Bloco #{$index} inválido.");

                continue;
            }

            $id = (string) ($node['id'] ?? '');
            $type = (string) ($node['type'] ?? '');

            if ($id === '' || in_array($id, $ids, true)) {
                $validator->errors()->add('flow_graph', 'Cada bloco precisa de um identificador único.');
            }
            $ids[] = $id;

            if (! in_array($type, self::NODE_TYPES, true)) {
                $validator->errors()->add('flow_graph', "Tipo de bloco desconhecido: {$type}");
            }

            if ($type === 'when') {
                $whenCount++;
            }
            if (in_array($type, self::EXECUTABLE_TYPES, true)) {
                $executableCount++;
            }

            if ($type === 'agent' && ! filled($node['agent_id'] ?? null)) {
                $validator->errors()->add('flow_graph', 'Bloco Agente precisa escolher qual cargo executar.');
            }

            if ($type === 'flow' && ! filled($node['target_flow_id'] ?? null)) {
                $validator->errors()->add('flow_graph', 'Bloco Subfluxo precisa escolher qual fluxo chamar.');
            }

            if ($type === 'connection' && ! filled($node['connection_action_id'] ?? null)) {
                $validator->errors()->add('flow_graph', 'Bloco Conexão precisa escolher uma ação de API.');
            }
        }

        if ($whenCount > 1) {
            $validator->errors()->add('flow_graph', 'Use apenas um bloco Quando por fluxo (o gatilho vem da agenda).');
        }

        if ($executableCount < 1) {
            $validator->errors()->add('flow_graph', 'Inclua pelo menos uma ação (agente, conexão, aviso ou subfluxo).');
        }

        $idSet = array_fill_keys($ids, true);

        foreach ($edges as $edge) {
            if (! is_array($edge)) {
                continue;
            }
            $from = (string) ($edge['from'] ?? '');
            $to = (string) ($edge['to'] ?? '');

            if ($from === '' || $to === '' || ! isset($idSet[$from]) || ! isset($idSet[$to])) {
                $validator->errors()->add('flow_graph', 'Há ligações apontando para blocos inexistentes.');
            }
        }

        $byId = [];
        foreach ($nodes as $node) {
            if (is_array($node) && filled($node['id'] ?? null)) {
                $byId[(string) $node['id']] = $node;
            }
        }

        foreach ($byId as $nodeId => $node) {
            if (($node['type'] ?? '') !== 'if') {
                continue;
            }

            $label = (string) ($node['label'] ?? 'Condição');
            $outgoing = array_values(array_filter(
                $edges,
                static fn ($edge) => is_array($edge) && (string) ($edge['from'] ?? '') === $nodeId,
            ));

            $hasYes = false;
            foreach ($outgoing as $edge) {
                $branch = $edge['branch'] ?? 'yes';
                if ($branch === 'yes' || $branch === null || $branch === '') {
                    $hasYes = true;
                    break;
                }
            }

            if (! $hasYes) {
                $validator->errors()->add('flow_graph', "O bloco \"{$label}\" precisa de uma ligação na saída Sim.");
            }
        }
    }
}
