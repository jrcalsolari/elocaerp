<?php

namespace App\Ai\Capabilities\Results;

/**
 * Resumo textual curto dos blocos de uma resposta, para o histórico do agente:
 * permite perguntas de acompanhamento ("e o segundo achado?") sem reenviar o JSON inteiro.
 */
final class ResultBlockSummarizer
{
    private const MAX_LENGTH = 1500;

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    public static function summarize(array $blocks): string
    {
        $lines = [];

        foreach ($blocks as $block) {
            $lines = [...$lines, ...self::linesFor($block)];
        }

        if ($lines === []) {
            return '';
        }

        return mb_substr("[Resultado apresentado na tela]\n".implode("\n", $lines), 0, self::MAX_LENGTH);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return list<string>
     */
    private static function linesFor(array $block): array
    {
        $records = fn (array $item) => isset($item['records'])
            ? ' ['.implode('; ', array_map(fn ($record) => "{$record['entity_type']}:{$record['id']} {$record['label']}", $item['records'])).']'
            : '';

        return match ($block['type'] ?? null) {
            'finding_card' => ["- Achado ({$block['severity']}, {$block['category']}): {$block['title']}".$records($block)],
            'money_panel' => array_map(
                fn (array $item) => "- Dinheiro ({$item['amount_class']}): {$item['title']} = R$ ".number_format((float) $item['amount'], 2, ',', '.').$records($item),
                $block['items'] ?? [],
            ),
            'hypothesis_list' => array_map(fn (array $item) => "- Hipótese ({$item['status']}): {$item['statement']}", $block['items'] ?? []),
            'simulator' => ["- Simulador {$block['simulation_key']}: {$block['title']} (base: ".json_encode($block['baseline'] ?? [], JSON_UNESCAPED_UNICODE).')'],
            'kpi_group' => array_map(fn (array $item) => "- Indicador {$item['label']}: {$item['value']}", $block['items'] ?? []),
            'analysis_coverage' => ['- Verificado: '.implode(', ', array_map(
                fn ($item) => is_array($item) ? $item['label'].(($item['status'] ?? 'ok') === 'attention' ? ' (atenção)' : ' (ok)') : (string) $item,
                $block['checked'] ?? [],
            ))],
            default => [],
        };
    }
}
