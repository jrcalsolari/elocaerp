<?php

namespace App\Ai\Support\ErpDataQuery;

use App\Enums\CommercialDocumentType;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Camada semântica: traduz "entidade + medidas + dimensões + filtros por rótulo" (config/ai_semantic.php)
 * na consulta estruturada do ErpDataQueryCompiler, que aplica allowlist, permissões e escopos.
 *
 * Valores de filtro chegam como o usuário fala ("aberto", "Silva", "pessoa jurídica") e são resolvidos aqui
 * contra o banco (status_definitions, enums, mapas), nunca adivinhados pela IA.
 */
final class BusinessQueryService
{
    public function __construct(
        private readonly ErpDataQueryRunner $runner,
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function entities(): array
    {
        return (array) config('ai_semantic.entities', []);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function run(array $input, User $user): array
    {
        $entityKey = Str::of((string) ($input['entity'] ?? ''))->lower()->trim()->toString();
        $entity = $this->entities()[$entityKey] ?? null;

        if ($entity === null) {
            throw new ErpDataQueryException("Entidade desconhecida: {$entityKey}. Use uma de: ".implode(', ', array_keys($this->entities())).'.');
        }

        $timeDimensions = (array) config('ai_semantic.time_dimensions', []);
        $dimensions = (array) ($entity['dimensions'] ?? []);
        $joins = [];
        $filters = (array) ($entity['filters'] ?? []);
        $interpretation = ['entidade' => $entity['label']];

        foreach ((array) ($entity['joins'] ?? []) as $join) {
            $joins[$join['alias'] ?? $join['table']] = $join;
        }

        $dateColumn = $this->dateColumn($entity, $input['date_field'] ?? null);

        $usedDimensions = [];
        $useDimension = function (string $key) use ($dimensions, &$joins, &$filters, &$usedDimensions): array {
            if (! isset($dimensions[$key])) {
                throw new ErpDataQueryException("Dimensão desconhecida: {$key}. Disponíveis: ".implode(', ', array_keys($dimensions)).'.');
            }

            $dimension = $dimensions[$key];

            if (! isset($usedDimensions[$key])) {
                foreach ((array) ($dimension['joins'] ?? []) as $join) {
                    $joins[$join['alias'] ?? $join['table']] = $join;
                }

                array_push($filters, ...(array) ($dimension['where'] ?? []));
                $usedDimensions[$key] = $dimension;
            }

            return $dimension;
        };

        // Agrupamentos
        $groupBy = [];
        $groupLabels = [];

        foreach ($this->strings($input['group_by'] ?? []) as $key) {
            $key = $this->normalizeKey($key);

            if (isset($timeDimensions[$key])) {
                if ($dateColumn === null) {
                    throw new ErpDataQueryException("A entidade {$entityKey} não tem data para agrupar por {$key}.");
                }

                $groupBy[] = ['column' => $dateColumn, 'bucket' => $timeDimensions[$key], 'alias' => $key];
                $groupLabels[] = $key;

                continue;
            }

            $dimension = $useDimension($key);
            $groupBy[] = ['column' => $dimension['column'], 'alias' => $key];
            $groupLabels[] = $dimension['label'];
        }

        if ($groupLabels !== []) {
            $interpretation['agrupado_por'] = implode(', ', $groupLabels);
        }

        // Filtros por dimensão (valores como o usuário fala)
        $filterDescriptions = [];

        foreach ((array) ($input['filters'] ?? []) as $filter) {
            if (! is_array($filter)) {
                continue;
            }

            $key = $this->normalizeKey((string) ($filter['dimension'] ?? ''));
            $values = $this->strings($filter['values'] ?? ($filter['value'] ?? []));

            if ($values === []) {
                continue;
            }

            $dimension = $useDimension($key);
            [$compiled, $description] = $this->dimensionFilter($entity, $dimension, $values, (bool) ($filter['exclude'] ?? false));
            $filters[] = $compiled;
            $filterDescriptions[] = "{$dimension['label']} {$description}";
        }

        // Segmentos nomeados
        foreach ($this->strings($input['segments'] ?? []) as $segmentKey) {
            $segmentKey = $this->normalizeKey($segmentKey);
            $segment = $entity['segments'][$segmentKey] ?? null;

            if ($segment === null) {
                throw new ErpDataQueryException("Segmento desconhecido: {$segmentKey}. Disponíveis: ".implode(', ', array_keys((array) ($entity['segments'] ?? []))).'.');
            }

            foreach ((array) ($segment['filters'] ?? []) as $segmentFilter) {
                $filters[] = $this->replaceTokens($segmentFilter);
            }

            if (isset($segment['ids'])) {
                $filters[] = $this->computedSegmentFilter($segment);
            }

            $filterDescriptions[] = $segment['label'];
        }

        // Período
        $from = $this->date($input['from'] ?? null, 'from');
        $to = $this->date($input['to'] ?? null, 'to');

        if (($from !== null || $to !== null) && $dateColumn === null) {
            throw new ErpDataQueryException("A entidade {$entityKey} não tem data para filtrar por período.");
        }

        if ($from !== null) {
            $filters[] = ['column' => $dateColumn, 'op' => '>=', 'value' => $from->toDateString()];
        }

        if ($to !== null) {
            $filters[] = ['column' => $dateColumn, 'op' => '<', 'value' => $to->addDay()->toDateString()];
        }

        if ($from !== null || $to !== null) {
            $interpretation['periodo'] = trim(($from?->toDateString() ?? 'início').' a '.($to?->toDateString() ?? 'hoje')).' (por '.Str::afterLast((string) $dateColumn, '.').')';
        }

        if ($filterDescriptions !== []) {
            $interpretation['filtros'] = implode('; ', $filterDescriptions);
        }

        if (strtolower((string) ($input['mode'] ?? '')) === 'list') {
            if ($groupBy !== []) {
                throw new ErpDataQueryException('No modo list não use group_by (para agrupar, use o modo padrão com medidas).');
            }

            return $this->runList($input, $entity, $entityKey, $joins, $filters, $dateColumn, $useDimension, $usedDimensions, $interpretation, $user);
        }

        // Medidas
        $measureKeys = array_map(fn (string $key) => $this->normalizeKey($key), $this->strings($input['measures'] ?? []));
        $measureKeys = $measureKeys !== [] ? $measureKeys : [array_key_first((array) $entity['measures'])];
        $aggregates = [];
        $measureLabels = [];

        foreach ($measureKeys as $key) {
            $measure = $entity['measures'][$key] ?? null;

            if ($measure === null) {
                throw new ErpDataQueryException("Medida desconhecida: {$key}. Disponíveis: ".implode(', ', array_keys((array) $entity['measures'])).'.');
            }

            foreach ($usedDimensions as $dimension) {
                if (isset($dimension['measure_overrides'][$key])) {
                    $measure = [...$measure, ...$dimension['measure_overrides'][$key]];
                }
            }

            foreach ((array) ($measure['joins'] ?? []) as $join) {
                $joins[$join['alias'] ?? $join['table']] ??= $join;
            }

            $aggregates[] = array_filter(['fn' => $measure['fn'], 'column' => $measure['column'], 'minus' => $measure['minus'] ?? null, 'alias' => $key], fn ($value) => $value !== null);
            $measureLabels[] = $measure['label'];
        }

        $interpretation['medidas'] = implode(', ', $measureLabels);

        $hasTime = array_filter($groupBy, fn (array $group) => isset($group['bucket'])) !== [];
        $direction = strtolower((string) ($input['order'] ?? '')) === 'asc' ? 'asc' : 'desc';
        $orderBy = $hasTime && ! isset($input['order'])
            ? [['by' => $groupBy[array_key_first(array_filter($groupBy, fn (array $group) => isset($group['bucket'])))]['alias'], 'direction' => 'asc']]
            : [['by' => $measureKeys[0], 'direction' => $direction]];

        $spec = [
            'table' => $entity['table'],
            'joins' => array_values($joins),
            'filters' => array_values($filters),
            'group_by' => $groupBy,
            'aggregates' => $aggregates,
            'order_by' => $groupBy === [] ? [] : $orderBy,
            'limit' => (int) ($input['limit'] ?? 0),
        ];

        $result = $this->runner->run($spec, $user);
        $result['rows'] = array_map(fn (array $row) => $this->labelRow($row, $entity, $usedDimensions), $result['rows']);
        $result['columns'] = $result['rows'] === [] ? [] : array_keys($result['rows'][0]);

        if ($groupBy !== []) {
            $totals = $this->runner->run([...$spec, 'group_by' => [], 'order_by' => [], 'limit' => 1], $user);
            $result['totals'] = $totals['rows'][0] ?? null;
        }

        unset($result['applied']);

        return ['interpretation' => $interpretation, ...$result];
    }

    /**
     * Modo lista: registros individuais (ex.: "quais chamados estão com SLA violado", "dados do cliente X").
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $entity
     * @param  array<string, array<string, mixed>>  $joins
     * @param  list<array<string, mixed>>  $filters
     * @param  array<string, array<string, mixed>>  $usedDimensions
     * @param  array<string, string>  $interpretation
     * @return array<string, mixed>
     */
    private function runList(array $input, array $entity, string $entityKey, array &$joins, array &$filters, ?string $dateColumn, callable $useDimension, array &$usedDimensions, array $interpretation, User $user): array
    {
        $columns = (array) ($entity['columns'] ?? []);
        $dimensions = (array) ($entity['dimensions'] ?? []);
        $fields = array_map(fn (string $key) => $this->normalizeKey($key), $this->strings($input['fields'] ?? []));
        $fields = $fields !== [] ? $fields : (array) ($entity['list'] ?? []);

        if ($fields === []) {
            throw new ErpDataQueryException("A entidade {$entityKey} não suporta listagem.");
        }

        $select = [];
        $fieldColumns = [];

        foreach ($fields as $field) {
            if (isset($columns[$field])) {
                $column = $columns[$field]['column'];

                foreach ((array) ($columns[$field]['joins'] ?? []) as $join) {
                    $joins[$join['alias'] ?? $join['table']] ??= $join;
                }
            } elseif (isset($dimensions[$field])) {
                $column = $useDimension($field)['column'];
            } else {
                throw new ErpDataQueryException("Campo desconhecido: {$field}. Campos disponíveis: ".implode(', ', array_unique([...array_keys($columns), ...array_keys($dimensions)])).'.');
            }

            $select[] = ['column' => $column, 'alias' => $field];
            $fieldColumns[$field] = $column;
        }

        $orderKey = isset($input['order_by']) ? $this->normalizeKey((string) $input['order_by']) : null;
        $direction = strtolower((string) ($input['order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $orderColumn = $orderKey !== null && isset($fieldColumns[$orderKey]) ? $fieldColumns[$orderKey] : ($dateColumn ?? reset($fieldColumns));

        $spec = [
            'table' => $entity['table'],
            'joins' => array_values($joins),
            'filters' => array_values($filters),
            'select' => $select,
            'order_by' => [['by' => $orderColumn, 'direction' => $direction]],
            'limit' => (int) ($input['limit'] ?? 0) ?: 20,
        ];

        $result = $this->runner->run($spec, $user);
        $rows = array_map(fn (array $row) => $this->labelRow($row, $entity, $usedDimensions), $result['rows']);

        $count = $this->runner->run([
            ...$spec,
            'select' => [],
            'order_by' => [],
            'aggregates' => [['fn' => 'count_distinct', 'column' => $entity['table'].'.id', 'alias' => 'total']],
            'limit' => 1,
        ], $user);

        $interpretation['modo'] = 'lista de registros';

        return [
            'interpretation' => $interpretation,
            'columns' => $rows === [] ? [] : array_keys($rows[0]),
            'rows' => $rows,
            'row_count' => count($rows),
            'total_records' => (int) ($count['rows'][0]['total'] ?? count($rows)),
            'truncated' => $result['truncated'],
        ];
    }

    /**
     * Segmento calculado por regra de negócio em PHP (ex.: SLA com horário de atendimento e feriados):
     * reaproveita o serviço da tela e filtra pelos IDs que ele devolve, para os números baterem com o painel.
     *
     * @param  array<string, mixed>  $segment
     * @return array<string, mixed>
     */
    private function computedSegmentFilter(array $segment): array
    {
        [$class, $method, $key] = array_pad((array) $segment['ids'], 3, null);
        $ids = app($class)->{$method}();
        $ids = $key !== null ? ($ids[$key] ?? []) : $ids;
        $ids = array_values(array_map('strval', (array) $ids));

        return [
            'column' => $segment['column'],
            'op' => 'in',
            'values' => $ids !== [] ? $ids : ['00000000-0000-0000-0000-000000000000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    private function dateColumn(array $entity, mixed $dateField): ?string
    {
        $dateField = is_string($dateField) ? $this->normalizeKey($dateField) : '';

        if ($dateField !== '' && isset($entity['dates'][$dateField])) {
            return $entity['dates'][$dateField];
        }

        if ($dateField !== '' && ! isset($entity['dates'][$dateField])) {
            $available = implode(', ', array_keys((array) ($entity['dates'] ?? [])));

            throw new ErpDataQueryException("date_field desconhecido: {$dateField}.".($available !== '' ? " Disponíveis: {$available}." : ' Esta entidade tem uma única data.'));
        }

        return $entity['date'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $entity
     * @param  array<string, mixed>  $dimension
     * @param  list<string>  $values
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function dimensionFilter(array $entity, array $dimension, array $values, bool $exclude): array
    {
        $column = $dimension['column'];
        $match = $dimension['match'] ?? 'like';

        $resolved = match ($match) {
            'status' => $this->resolveStatuses($entity, $values),
            'enum' => $this->resolveEnum((string) $dimension['enum'], $values),
            'map' => $this->resolveMap((array) $dimension['values'], $values, (string) $dimension['label']),
            default => null,
        };

        if ($resolved !== null) {
            $keys = array_keys($resolved);

            return [
                ['column' => $column, 'op' => $exclude ? 'not_in' : 'in', 'values' => array_map('strval', $keys)],
                ($exclude ? 'diferente de ' : '= ').implode(' ou ', array_map(fn ($key, $label) => "{$label} ({$key})", $keys, $resolved)),
            ];
        }

        if ($match === 'like' && count($values) === 1 && ! $exclude) {
            return [['column' => $column, 'op' => 'like', 'value' => $values[0]], "contém \"{$values[0]}\""];
        }

        return [
            ['column' => $column, 'op' => $exclude ? 'not_in' : 'in', 'values' => $values],
            ($exclude ? 'diferente de ' : '= ').implode(' ou ', $values),
        ];
    }

    /**
     * @param  array<string, mixed>  $entity
     * @param  list<string>  $values
     * @return array<string, string> key => label
     */
    private function resolveStatuses(array $entity, array $values): array
    {
        $catalog = $this->statusCatalog($entity);

        if ($catalog === []) {
            return array_combine($values, $values);
        }

        $segments = (array) ($entity['segments'] ?? []);
        $hint = $segments === [] ? '' : ' Condições que não são status (prazo, SLA, vencimento) ficam em segments: '
            .implode(', ', array_map(fn ($key, $segment) => "{$key} ({$segment['label']})", array_keys($segments), $segments)).'.';

        return $this->matchCatalog($catalog, $values, 'status', $hint);
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array<string, string> key => label
     */
    public function statusCatalog(array $entity): array
    {
        $statusEntity = $entity['status_entity'] ?? null;

        if ($statusEntity === null) {
            return [];
        }

        if (($entity['table'] ?? null) === 'commercial_documents' && ($type = CommercialDocumentType::tryFrom((string) $statusEntity)) !== null) {
            $statusEntity = $type->statusEntityType()->value;
        }

        return DB::table('status_definitions')
            ->where('entity_type', $statusEntity)
            ->orderBy('sort_order')
            ->pluck('label', 'key')
            ->map(fn ($label) => (string) $label)
            ->all();
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private function resolveEnum(string $enum, array $values): array
    {
        $catalog = [];

        foreach ($enum::cases() as $case) {
            $catalog[(string) $case->value] = method_exists($case, 'label') ? $case->label() : (string) $case->value;
        }

        return $this->matchCatalog($catalog, $values, 'valor');
    }

    /**
     * @param  array<string, mixed>  $map  rótulo => valor
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private function resolveMap(array $map, array $values, string $label): array
    {
        $resolved = [];

        foreach ($values as $value) {
            $normalized = $this->normalize($value);
            $found = null;

            foreach ($map as $text => $stored) {
                $candidate = $this->normalize((string) $text);

                if ($candidate === $normalized || $this->singular($candidate) === $this->singular($normalized) || $this->normalize((string) $stored) === $normalized) {
                    $found = [(string) $stored, (string) $text];
                    break;
                }
            }

            if ($found === null) {
                throw new ErpDataQueryException("Valor \"{$value}\" não reconhecido para {$label}. Opções: ".implode(', ', array_keys($map)).'.');
            }

            $resolved[$found[0]] = $found[1];
        }

        return $resolved;
    }

    /**
     * Casa termos do usuário com um catálogo key => label: igualdade, plural/singular e prefixo, sem acentos.
     *
     * @param  array<string, string>  $catalog
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private function matchCatalog(array $catalog, array $values, string $what, string $hint = ''): array
    {
        $resolved = [];

        foreach ($values as $value) {
            $term = $this->singular($this->normalize($value));
            $matches = [];

            foreach ($catalog as $key => $label) {
                $candidates = [$this->singular($this->normalize((string) $key)), $this->singular($this->normalize($label))];

                if (in_array($term, $candidates, true)) {
                    $matches = [$key => $label];
                    break;
                }

                foreach ($candidates as $candidate) {
                    if (strlen($term) >= 4 && strlen($candidate) >= 4 && (str_starts_with($candidate, $term) || str_starts_with($term, $candidate))) {
                        $matches[$key] = $label;
                    }
                }
            }

            if ($matches === []) {
                $options = implode(', ', array_map(fn ($key, $label) => "{$label} ({$key})", array_keys($catalog), $catalog));

                throw new ErpDataQueryException("Não existe {$what} \"{$value}\". Opções: {$options}.{$hint}");
            }

            $resolved += $matches;
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $entity
     * @param  array<string, array<string, mixed>>  $usedDimensions
     * @return array<string, mixed>
     */
    private function labelRow(array $row, array $entity, array $usedDimensions): array
    {
        foreach ($usedDimensions as $key => $dimension) {
            if (! array_key_exists($key, $row) || $row[$key] === null) {
                continue;
            }

            $label = match ($dimension['match'] ?? 'like') {
                'status' => $this->statusCatalog($entity)[(string) $row[$key]] ?? null,
                'enum' => ($case = ((string) $dimension['enum'])::tryFrom((string) $row[$key])) !== null && method_exists($case, 'label') ? $case->label() : null,
                'map' => $dimension['labels'][$row[$key]] ?? array_search($row[$key], (array) $dimension['values'], false) ?: null,
                default => null,
            };

            if ($label !== null) {
                $row[$key] = $label;
            }
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    private function replaceTokens(array $filter): array
    {
        $today = CarbonImmutable::now()->toDateString();

        array_walk_recursive($filter, function (&$value) use ($today) {
            if ($value === '{today}') {
                $value = $today;
            }
        });

        return $filter;
    }

    private function date(mixed $value, string $field): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            throw new ErpDataQueryException("{$field} deve estar no formato YYYY-MM-DD.");
        }

        return CarbonImmutable::parse(substr($value, 0, 10))->startOfDay();
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        if (is_string($value)) {
            $value = [$value];
        }

        return array_values(array_filter(
            array_map(fn ($item) => is_scalar($item) ? trim((string) $item) : '', (array) $value),
            fn (string $item) => $item !== '',
        ));
    }

    private function normalizeKey(string $value): string
    {
        return str_replace([' ', '-'], '_', $this->normalize($value));
    }

    private function normalize(string $value): string
    {
        return Str::of(Str::ascii($value))->lower()->squish()->toString();
    }

    private function singular(string $value): string
    {
        return implode(' ', array_map(
            fn (string $word) => strlen($word) > 3 && str_ends_with($word, 's') ? substr($word, 0, -1) : $word,
            explode(' ', $value),
        ));
    }
}
