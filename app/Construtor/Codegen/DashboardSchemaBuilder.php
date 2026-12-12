<?php

namespace App\Construtor\Codegen;

class DashboardSchemaBuilder
{
    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function build(array $params, string $message = ''): array
    {
        $apiPath = $params['path'] ?? '/api/v1/partners/clients';
        $title = $params['title'] ?? $this->detectTitle($message) ?? 'Dashboard de Clientes';
        $metrics = $this->resolveMetrics($message, $apiPath);
        $chartMetrics = $this->chartSections($apiPath);

        $components = [
            ['id' => 'dashboard-heading', 'type' => 'heading', 'text' => $title, 'level' => 1],
            [
                'id' => 'metrics-grid',
                'type' => 'grid',
                'columns' => 3,
                'components' => $metrics,
            ],
            ['id' => 'charts-heading', 'type' => 'heading', 'text' => 'Gráficos', 'level' => 2],
            [
                'id' => 'charts-grid',
                'type' => 'grid',
                'columns' => 3,
                'components' => $chartMetrics,
            ],
        ];

        return [
            'name' => $title,
            'description' => '',
            'layout' => [
                'type' => 'page',
                'id' => 'page-root',
                'components' => $components,
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveMetrics(string $message, string $apiPath): array
    {
        $parsed = $this->parseNumberedMetrics($message);

        if ($parsed !== []) {
            return array_map(
                fn (array $metric, int $index) => $this->metricComponent("metric-{$index}", $metric['label'], $apiPath, $metric['query']),
                $parsed,
                array_keys($parsed),
            );
        }

        return array_map(
            fn (array $metric, int $index) => $this->metricComponent("metric-{$index}", $metric['label'], $apiPath, $metric['query']),
            $this->defaultClientMetrics(),
            array_keys($this->defaultClientMetrics()),
        );
    }

    /**
     * @return list<array{label: string, query: array<string, mixed>}>
     */
    private function defaultClientMetrics(): array
    {
        return [
            ['label' => 'Total de clientes', 'query' => ['per_page' => 1]],
            ['label' => 'Clientes ativos', 'query' => ['per_page' => 1, 'status' => 'active']],
            ['label' => 'Clientes inativos', 'query' => ['per_page' => 1, 'status' => 'inactive']],
            ['label' => 'Pessoa física (PF)', 'query' => ['per_page' => 1, 'type' => 'pf']],
            ['label' => 'Pessoa jurídica (PJ)', 'query' => ['per_page' => 1, 'type' => 'pj']],
            ['label' => 'Com e-mail', 'query' => ['per_page' => 1, 'has_email' => 1]],
            ['label' => 'Com telefone', 'query' => ['per_page' => 1, 'has_phone' => 1]],
            ['label' => 'Com documento', 'query' => ['per_page' => 1, 'has_document' => 1]],
            ['label' => 'Estrangeiros', 'query' => ['per_page' => 1, 'type' => 'foreign']],
            ['label' => 'Novos (30 dias)', 'query' => ['per_page' => 1, 'created_within_days' => 30]],
        ];
    }

    /**
     * @return list<array{label: string, query: array<string, mixed>}>
     */
    private function parseNumberedMetrics(string $message): array
    {
        $metrics = [];

        if (! preg_match_all('/^\s*\d+\.\s*(.+)$/mu', $message, $matches, PREG_SET_ORDER)) {
            return [];
        }

        foreach ($matches as $match) {
            $line = trim($match[1]);
            $query = ['per_page' => 1];

            if (preg_match('/status\s*=\s*active/u', $line)) {
                $query['status'] = 'active';
            } elseif (preg_match('/status\s*=\s*inactive/u', $line)) {
                $query['status'] = 'inactive';
            }

            if (preg_match('/type\s*=\s*pf/u', $line)) {
                $query['type'] = 'pf';
            } elseif (preg_match('/type\s*=\s*pj/u', $line)) {
                $query['type'] = 'pj';
            } elseif (preg_match('/type\s*=\s*foreign/u', $line)) {
                $query['type'] = 'foreign';
            }

            if (str_contains(mb_strtolower($line), 'e-mail') || str_contains(mb_strtolower($line), 'email')) {
                $query['has_email'] = 1;
            }

            if (str_contains(mb_strtolower($line), 'telefone')) {
                $query['has_phone'] = 1;
            }

            if (str_contains(mb_strtolower($line), 'documento') || str_contains(mb_strtolower($line), 'cpf') || str_contains(mb_strtolower($line), 'cnpj')) {
                $query['has_document'] = 1;
            }

            if (preg_match('/(\d+)\s*dias/u', $line, $daysMatch)) {
                $query['created_within_days'] = (int) $daysMatch[1];
            }

            $label = preg_replace('/\s*\([^)]*\)\s*$/u', '', $line) ?? $line;
            $metrics[] = ['label' => trim($label), 'query' => $query];
        }

        return $metrics;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chartSections(string $apiPath): array
    {
        return [
            $this->pieChart(
                'chart-pf-pj',
                'PF vs PJ',
                $apiPath,
                [
                    ['label' => 'PF', 'color' => 'blue', 'query' => ['per_page' => 1, 'type' => 'pf']],
                    ['label' => 'PJ', 'color' => 'emerald', 'query' => ['per_page' => 1, 'type' => 'pj']],
                ],
            ),
            $this->barChart(
                'chart-status',
                'Ativos vs Inativos',
                $apiPath,
                [
                    ['label' => 'Ativos', 'color' => 'blue', 'query' => ['per_page' => 1, 'status' => 'active']],
                    ['label' => 'Inativos', 'color' => 'rose', 'query' => ['per_page' => 1, 'status' => 'inactive']],
                ],
            ),
            $this->lineChart(
                'chart-monthly',
                'Evolução mensal de cadastros',
                $apiPath,
            ),
        ];
    }

    /**
     * @param  list<array{label: string, color: string, query: array<string, mixed>}>  $slices
     * @return array<string, mixed>
     */
    private function pieChart(string $id, string $title, string $apiPath, array $slices): array
    {
        return [
            'id' => $id,
            'type' => 'chart',
            'chartType' => 'pie',
            'title' => $title,
            'series' => array_map(
                fn (array $slice) => [
                    'label' => $slice['label'],
                    'color' => $slice['color'],
                    'dataSource' => [
                        'api' => [
                            'method' => 'GET',
                            'path' => $apiPath,
                            'query' => $slice['query'],
                        ],
                    ],
                    'aggregation' => ['type' => 'count'],
                ],
                $slices,
            ),
        ];
    }

    /**
     * @param  list<array{label: string, color: string, query: array<string, mixed>}>  $bars
     * @return array<string, mixed>
     */
    private function barChart(string $id, string $title, string $apiPath, array $bars): array
    {
        return [
            'id' => $id,
            'type' => 'chart',
            'chartType' => 'bar',
            'title' => $title,
            'series' => array_map(
                fn (array $bar) => [
                    'label' => $bar['label'],
                    'color' => $bar['color'],
                    'dataSource' => [
                        'api' => [
                            'method' => 'GET',
                            'path' => $apiPath,
                            'query' => $bar['query'],
                        ],
                    ],
                    'aggregation' => ['type' => 'count'],
                ],
                $bars,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lineChart(string $id, string $title, string $apiPath): array
    {
        return [
            'id' => $id,
            'type' => 'chart',
            'chartType' => 'line',
            'title' => $title,
            'lineSource' => [
                'api' => [
                    'method' => 'GET',
                    'path' => $apiPath,
                    'query' => ['per_page' => 100],
                ],
                'field' => 'created_at',
            ],
            'series' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function metricComponent(string $id, string $label, string $apiPath, array $query): array
    {
        return [
            'id' => $id,
            'type' => 'metric',
            'label' => $label,
            'dataSource' => [
                'api' => [
                    'method' => 'GET',
                    'path' => $apiPath,
                    'query' => $query,
                ],
            ],
            'aggregation' => ['type' => 'count'],
        ];
    }

    private function detectTitle(string $message): ?string
    {
        $normalized = mb_strtolower($message);

        if (str_contains($normalized, 'cliente')) {
            return 'Dashboard de Clientes';
        }

        if (str_contains($normalized, 'fornecedor')) {
            return 'Dashboard de Fornecedores';
        }

        if (str_contains($normalized, 'lead')) {
            return 'Dashboard de Leads';
        }

        if (str_contains($normalized, 'produto')) {
            return 'Dashboard de Produtos';
        }

        return null;
    }
}
