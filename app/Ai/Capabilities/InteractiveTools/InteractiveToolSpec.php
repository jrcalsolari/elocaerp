<?php

namespace App\Ai\Capabilities\InteractiveTools;

use App\Ai\Support\ErpDataQuery\ErpDataQueryCatalog;
use App\Ai\Support\ErpDataQuery\ErpDataQueryException;
use App\Ai\Support\ErpDataQuery\ErpDataQueryRunner;
use App\Models\User;
use App\Support\Expressions\SafeExpression;
use App\Support\Expressions\SafeExpressionException;

/**
 * Linguagem declarativa das ferramentas criadas pelo copiloto ("Criar ferramenta").
 *
 * Nunca há código nem SQL: entradas com limites, fórmulas na gramática do SafeExpression (as mesmas no PHP e
 * no navegador), componentes de uma lista fechada e consultas no formato JSON do ErpDataQueryCompiler,
 * reexecutadas no servidor com as permissões de quem abre — só agregados e poucas linhas.
 */
final class InteractiveToolSpec
{
    public const INPUT_TYPES = ['number', 'currency', 'percent', 'slider', 'select', 'date'];

    public const FORMATS = ['currency', 'number', 'percent'];

    public const SECTION_TYPES = ['kpis', 'table', 'chart', 'scenarios', 'cards'];

    private const MAX_INPUTS = 8;

    private const MAX_OUTPUTS = 10;

    private const MAX_DATASETS = 3;

    private const MAX_SECTIONS = 6;

    private const MAX_DATASET_ROWS = 50;

    private const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,30}$/';

    private const AGGREGATE_LABELS = [
        'count' => 'Quantidade',
        'count_distinct' => 'Quantidade distinta',
        'sum' => 'Soma',
        'avg' => 'Média',
        'min' => 'Mínimo',
        'max' => 'Máximo',
    ];

    public function __construct(
        private readonly ErpDataQueryRunner $runner,
        private readonly ErpDataQueryCatalog $catalog,
    ) {}

    /**
     * Valida e normaliza a definição. Lança InvalidInteractiveToolSpec com o motivo quando algo não é aceito.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     *
     * @throws InvalidInteractiveToolSpec
     */
    public function normalize(array $spec): array
    {
        $title = $this->text($spec['title'] ?? null, 120) ?? throw new InvalidInteractiveToolSpec('Informe o título da ferramenta.');
        $datasets = $this->datasets($spec['datasets'] ?? []);
        $datasetVariables = array_merge([], ...array_map(fn (array $dataset) => $dataset['variables'], $datasets));
        $inputs = $this->inputs($spec['inputs'] ?? [], $datasetVariables);
        $variables = [
            ...array_column(array_filter($inputs, fn (array $input) => $input['type'] !== 'date'), 'key'),
            ...$datasetVariables,
        ];
        $outputs = $this->outputs($spec['outputs'] ?? [], $variables);
        $sections = $this->sections($spec['sections'] ?? [], $inputs, $outputs, $datasets);

        return [
            'title' => $title,
            'description' => $this->text($spec['description'] ?? null, 300),
            'inputs' => $inputs,
            'datasets' => array_map(fn (array $dataset) => collect($dataset)->except('variables')->all(), $datasets),
            'outputs' => $outputs,
            'sections' => $sections,
            'premises' => $this->freeTexts($this->texts($spec['premises'] ?? [], 6, 240), 'premissas'),
        ];
    }

    /**
     * Executa as consultas da ferramenta com as permissões do usuário e devolve o bloco pronto para a tela.
     *
     * @param  array<string, mixed>  $normalized  saída de normalize()
     * @return array<string, mixed>
     */
    public function render(array $normalized, User $user): array
    {
        $data = [];
        $baseline = [];
        $unavailable = [];

        foreach ($normalized['datasets'] as $dataset) {
            try {
                $result = $this->runner->run($dataset['query'], $user);
            } catch (ErpDataQueryException $exception) {
                $unavailable[] = "{$dataset['label']}: {$exception->getMessage()}";
                $data[$dataset['key']] = ['columns' => [], 'rows' => []];

                continue;
            }

            $rows = array_slice($result['rows'], 0, self::MAX_DATASET_ROWS);
            $data[$dataset['key']] = ['columns' => $result['columns'], 'rows' => $rows, 'truncated' => (bool) $result['truncated']];

            if ($dataset['scalar'] && isset($rows[0])) {
                foreach ($rows[0] as $alias => $value) {
                    $baseline["{$dataset['key']}_{$alias}"] = is_numeric($value) ? (float) $value : null;
                }
            }
        }

        foreach ($normalized['datasets'] as $dataset) {
            if ($dataset['scalar']) {
                foreach ($dataset['aliases'] as $alias) {
                    $baseline["{$dataset['key']}_{$alias}"] ??= null;
                }
            }
        }

        return [
            ...$normalized,
            'origins' => $this->origins($normalized['datasets']),
            'inputs' => array_map(fn (array $input) => $this->withDataDefault($input, $baseline), $normalized['inputs']),
            'baseline' => $baseline,
            'data' => $data,
            'unavailable' => $unavailable,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function inputs(mixed $inputs, array $datasetVariables = []): array
    {
        $normalized = [];

        foreach ($this->list($inputs, self::MAX_INPUTS, 'entradas') as $input) {
            $key = $this->key($input['key'] ?? null, 'entrada');
            $type = (string) ($input['type'] ?? 'number');

            if (! in_array($type, self::INPUT_TYPES, true)) {
                throw new InvalidInteractiveToolSpec("Tipo de entrada não permitido: {$type}. Use ".implode(', ', self::INPUT_TYPES).'.');
            }

            $item = [
                'key' => $key,
                'label' => $this->text($input['label'] ?? null, 80) ?? $key,
                'type' => $type,
                'format' => match ($type) {
                    'currency' => 'currency',
                    'percent' => 'percent',
                    default => in_array($input['format'] ?? null, self::FORMATS, true) ? $input['format'] : 'number',
                },
            ];

            if ($type === 'date') {
                $item['default'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($input['default'] ?? '')) ? $input['default'] : now()->toDateString();
            } elseif ($type === 'select') {
                $options = [];

                foreach ($this->list($input['options'] ?? [], 12, 'opções') as $option) {
                    if (! is_numeric($option['value'] ?? null)) {
                        throw new InvalidInteractiveToolSpec("As opções de \"{$item['label']}\" precisam ter valor numérico.");
                    }

                    $options[] = ['value' => (float) $option['value'], 'label' => $this->text($option['label'] ?? null, 60) ?? (string) $option['value']];
                }

                if ($options === []) {
                    throw new InvalidInteractiveToolSpec("A seleção \"{$item['label']}\" precisa de opções.");
                }

                $item['options'] = $options;
                $item['default'] = is_numeric($input['default'] ?? null) ? (float) $input['default'] : $options[0]['value'];
            } else {
                $min = is_numeric($input['min'] ?? null) ? (float) $input['min'] : 0.0;
                $max = is_numeric($input['max'] ?? null) ? (float) $input['max'] : max($min + 100, $min * 10);

                if ($max <= $min) {
                    throw new InvalidInteractiveToolSpec("Limites inválidos em \"{$item['label']}\": o máximo precisa ser maior que o mínimo.");
                }

                if ($type === 'percent' && $max <= 1) {
                    throw new InvalidInteractiveToolSpec("\"{$item['label']}\" é percentual: use a escala 0–100 (ex.: 70 para 70%) e divida por 100 na fórmula.");
                }

                $item['min'] = $min;
                $item['max'] = $max;
                $item['step'] = is_numeric($input['step'] ?? null) && (float) $input['step'] > 0 ? (float) $input['step'] : 1.0;
                $item['default'] = min($max, max($min, is_numeric($input['default'] ?? null) ? (float) $input['default'] : $min));

                if (($input['default_from'] ?? null) !== null) {
                    $source = (string) $input['default_from'];

                    if (! in_array($source, $datasetVariables, true)) {
                        throw new InvalidInteractiveToolSpec("\"{$item['label']}\" usa default_from \"{$source}\", que não é um total de consulta declarada (use {consulta}_{alias}).");
                    }

                    $item['default_from'] = $source;
                }
            }

            $normalized[$key] = $item;
        }

        return array_values($normalized);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function datasets(mixed $datasets): array
    {
        $normalized = [];

        foreach ($this->list($datasets, self::MAX_DATASETS, 'consultas') as $dataset) {
            $key = $this->key($dataset['key'] ?? null, 'consulta');
            $query = $dataset['query'] ?? null;

            if (! is_array($query)) {
                throw new InvalidInteractiveToolSpec("A consulta \"{$key}\" precisa ser o JSON da consulta (tabela, filtros, agrupamentos e agregações), nunca SQL.");
            }

            $aggregates = is_array($query['aggregates'] ?? null) ? $query['aggregates'] : [];

            if ($aggregates === [] || ! empty($query['select'])) {
                throw new InvalidInteractiveToolSpec("A consulta \"{$key}\" só pode devolver totais (aggregates), sem listar registros.");
            }

            $aliases = [];

            foreach ($aggregates as $aggregate) {
                $alias = is_array($aggregate) ? (string) ($aggregate['alias'] ?? '') : '';

                if (! preg_match(self::KEY_PATTERN, $alias)) {
                    throw new InvalidInteractiveToolSpec("Cada agregação da consulta \"{$key}\" precisa de alias em minúsculas (ex.: total_receber).");
                }

                $aliases[] = $alias;
            }

            $scalar = empty($query['group_by']);
            $query['limit'] = min(self::MAX_DATASET_ROWS, max(1, (int) ($query['limit'] ?? self::MAX_DATASET_ROWS)));

            $normalized[$key] = [
                'key' => $key,
                'label' => $this->text($dataset['label'] ?? null, 80) ?? $key,
                'query' => $query,
                'scalar' => $scalar,
                'aliases' => $aliases,
                'variables' => $scalar ? array_map(fn (string $alias) => "{$key}_{$alias}", $aliases) : [],
            ];
        }

        return array_values($normalized);
    }

    /**
     * @param  list<string>  $variables
     * @return list<array<string, mixed>>
     */
    private function outputs(mixed $outputs, array $variables): array
    {
        $normalized = [];
        $known = $variables;

        foreach ($this->list($outputs, self::MAX_OUTPUTS, 'resultados') as $output) {
            $key = $this->key($output['key'] ?? null, 'resultado');
            $formula = trim((string) ($output['formula'] ?? ''));

            try {
                SafeExpression::validate($formula, $known);
            } catch (SafeExpressionException $exception) {
                throw new InvalidInteractiveToolSpec("Fórmula de \"{$key}\" recusada: {$exception->getMessage()}");
            }

            $normalized[] = [
                'key' => $key,
                'label' => $this->text($output['label'] ?? null, 80) ?? $key,
                'formula' => $formula,
                'format' => in_array($output['format'] ?? null, self::FORMATS, true) ? $output['format'] : 'number',
                'better' => in_array($output['better'] ?? null, ['higher', 'lower'], true) ? $output['better'] : null,
            ];
            // Resultados posteriores podem usar os anteriores (avaliação em ordem, igual no navegador).
            $known[] = $key;
        }

        if ($normalized === []) {
            throw new InvalidInteractiveToolSpec('A ferramenta precisa de pelo menos um resultado calculado.');
        }

        return $normalized;
    }

    /**
     * @param  list<array<string, mixed>>  $inputs
     * @param  list<array<string, mixed>>  $outputs
     * @param  list<array<string, mixed>>  $datasets
     * @return list<array<string, mixed>>
     */
    private function sections(mixed $sections, array $inputs, array $outputs, array $datasets): array
    {
        $outputKeys = array_column($outputs, 'key');
        $inputKeys = array_column($inputs, 'key');
        $datasetsByKey = collect($datasets)->keyBy('key');
        $normalized = [];

        foreach ($this->list($sections, self::MAX_SECTIONS, 'seções') as $section) {
            $type = (string) ($section['type'] ?? '');

            if (! in_array($type, self::SECTION_TYPES, true)) {
                throw new InvalidInteractiveToolSpec("Componente não permitido: {$type}. Use ".implode(', ', self::SECTION_TYPES).'.');
            }

            $title = $this->text($section['title'] ?? null, 100);

            $normalized[] = match ($type) {
                'kpis' => ['type' => 'kpis', 'title' => $title, 'outputs' => $this->knownKeys($section['outputs'] ?? $outputKeys, $outputKeys, 'resultado')],
                'cards' => ['type' => 'cards', 'title' => $title, 'items' => array_map(fn (array $card) => [
                    'title' => $this->text($card['title'] ?? null, 80) ?? '',
                    'text' => $this->freeTexts([$this->text($card['text'] ?? null, 300) ?? ''], 'cartões')[0],
                ], $this->list($section['items'] ?? [], 6, 'cartões'))],
                'scenarios' => $this->scenarios($section, $title, $inputs, $inputKeys, $outputKeys),
                'table', 'chart' => $this->datasetSection($type, $section, $title, $datasetsByKey->all()),
            };
        }

        return $normalized !== [] ? $normalized : [['type' => 'kpis', 'title' => null, 'outputs' => $outputKeys]];
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  list<array<string, mixed>>  $inputs
     * @param  list<string>  $inputKeys
     * @param  list<string>  $outputKeys
     * @return array<string, mixed>
     */
    private function scenarios(array $section, ?string $title, array $inputs, array $inputKeys, array $outputKeys): array
    {
        $input = (string) ($section['input'] ?? '');

        if (! in_array($input, $inputKeys, true) || collect($inputs)->firstWhere('key', $input)['type'] === 'date') {
            throw new InvalidInteractiveToolSpec("Os cenários precisam variar uma entrada numérica declarada (recebi \"{$input}\").");
        }

        $values = array_values(array_map('floatval', array_filter(
            array_slice(is_array($section['values'] ?? null) ? $section['values'] : [], 0, 6),
            'is_numeric',
        )));

        if (count($values) < 2) {
            throw new InvalidInteractiveToolSpec('Os cenários precisam de pelo menos dois valores para comparar.');
        }

        return [
            'type' => 'scenarios',
            'title' => $title,
            'input' => $input,
            'values' => $values,
            'outputs' => $this->knownKeys($section['outputs'] ?? $outputKeys, $outputKeys, 'resultado'),
            'chart' => (bool) ($section['chart'] ?? true),
        ];
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  array<string, array<string, mixed>>  $datasets
     * @return array<string, mixed>
     */
    private function datasetSection(string $type, array $section, ?string $title, array $datasets): array
    {
        $key = (string) ($section['dataset'] ?? '');

        if (! isset($datasets[$key])) {
            throw new InvalidInteractiveToolSpec("A seção {$type} usa uma consulta que não foi declarada: \"{$key}\".");
        }

        $normalized = ['type' => $type, 'title' => $title ?? $datasets[$key]['label'], 'dataset' => $key];

        if ($type === 'chart') {
            $normalized['chart_type'] = in_array($section['chart_type'] ?? null, ['line', 'column', 'bar'], true) ? $section['chart_type'] : 'column';
            $normalized['label_column'] = $this->text($section['label_column'] ?? null, 60);
            $normalized['value_columns'] = $this->knownKeys($section['value_columns'] ?? $datasets[$key]['aliases'], $datasets[$key]['aliases'], 'agregação');
            $normalized['format'] = in_array($section['format'] ?? null, self::FORMATS, true) ? $section['format'] : 'number';
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private function knownKeys(mixed $keys, array $allowed, string $what): array
    {
        $keys = is_array($keys) ? array_values(array_map('strval', $keys)) : [];
        $unknown = array_diff($keys, $allowed);

        if ($unknown !== []) {
            throw new InvalidInteractiveToolSpec("Referência a {$what} inexistente: ".implode(', ', $unknown).'.');
        }

        return $keys !== [] ? $keys : $allowed;
    }

    private function key(mixed $value, string $what): string
    {
        $key = is_string($value) ? trim($value) : '';

        if (! preg_match(self::KEY_PATTERN, $key)) {
            throw new InvalidInteractiveToolSpec("Chave de {$what} inválida: \"{$key}\". Use minúsculas, números e _ (ex.: taxa_ocupacao).");
        }

        return $key;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(mixed $items, int $max, string $what): array
    {
        if (! is_array($items)) {
            throw new InvalidInteractiveToolSpec("{$what} precisa ser uma lista.");
        }

        if (count($items) > $max) {
            throw new InvalidInteractiveToolSpec("No máximo {$max} {$what}.");
        }

        return array_values(array_filter($items, 'is_array'));
    }

    private function text(mixed $value, int $max): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim(strip_tags((string) $value));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /**
     * Textos livres não carregam valores da empresa: dinheiro digitado pelo modelo não tem origem verificável.
     *
     * @param  list<string>  $texts
     * @return list<string>
     *
     * @throws InvalidInteractiveToolSpec
     */
    private function freeTexts(array $texts, string $where): array
    {
        foreach ($texts as $text) {
            if (preg_match('/R\$\s*\d/u', $text)) {
                throw new InvalidInteractiveToolSpec("Não escreva valores em reais nos {$where} (\"{$text}\"): mostre números da empresa como resultado (output) de uma consulta ou como default_from de uma entrada.");
            }
        }

        return $texts;
    }

    /**
     * O que cada total realmente calcula, descrito pelo sistema a partir da consulta e dos comentários das colunas
     * (o rótulo escrito pelo modelo pode errar; a origem não).
     *
     * @param  list<array<string, mixed>>  $datasets
     * @return array<string, string>
     */
    private function origins(array $datasets): array
    {
        $origins = [];

        foreach ($datasets as $dataset) {
            if (! $dataset['scalar']) {
                continue;
            }

            $table = (string) ($dataset['query']['table'] ?? '');
            $filters = collect(is_array($dataset['query']['filters'] ?? null) ? $dataset['query']['filters'] : [])
                ->filter(fn ($filter) => is_array($filter) && isset($filter['column']))
                ->map(fn (array $filter) => trim($filter['column'].' '.($filter['op'] ?? '=').' '.(is_array($filter['values'] ?? null)
                    ? implode(', ', array_map('strval', $filter['values']))
                    : (is_scalar($filter['value'] ?? null) ? (string) $filter['value'] : ''))))
                ->implode('; ');

            foreach ($dataset['query']['aggregates'] as $aggregate) {
                $function = strtolower((string) ($aggregate['fn'] ?? 'count'));
                $column = (string) ($aggregate['column'] ?? '');
                $label = self::AGGREGATE_LABELS[$function] ?? $function;
                $what = $column === '' ? "registros de {$table}" : $this->columnMeaning($column).' ('.$column.')';

                $origins["{$dataset['key']}_{$aggregate['alias']}"] = "{$label} de {$what}".($filters !== '' ? ", onde {$filters}" : '').'.';
            }
        }

        return $origins;
    }

    private function columnMeaning(string $qualified): string
    {
        [$table, $column] = array_pad(explode('.', $qualified, 2), 2, null);

        if ($column === null || ! $this->catalog->isAllowed((string) $table)) {
            return $qualified;
        }

        $comment = (string) (collect($this->catalog->columns((string) $table))->firstWhere('name', $column)['comment'] ?? '');
        $meaning = trim((string) preg_replace('/\s*(Formato:|FK:|\[).*$/su', '', $comment), " .\t\n");

        return $meaning !== '' ? '"'.mb_substr($meaning, 0, 80).'"' : $qualified;
    }

    /**
     * Entrada com default_from começa no valor real da empresa (limites ampliados se preciso, nunca cortando o dado).
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, float|null>  $baseline
     * @return array<string, mixed>
     */
    private function withDataDefault(array $input, array $baseline): array
    {
        $value = isset($input['default_from']) ? ($baseline[$input['default_from']] ?? null) : null;

        if ($value === null) {
            return $input;
        }

        $input['min'] = min($input['min'], floor($value));
        $input['max'] = max($input['max'], ceil($value * 1.5));
        $input['default'] = round($value, 2);

        return $input;
    }

    /**
     * @return list<string>
     */
    private function texts(mixed $values, int $limit, int $max): array
    {
        return is_array($values)
            ? array_values(array_filter(array_map(fn ($value) => $this->text($value, $max), array_slice($values, 0, $limit))))
            : [];
    }
}
