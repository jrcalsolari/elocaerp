<?php

namespace App\Services\Tql;

use App\Support\Tql\TqlMonthValue;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Compilador TQL genérico pra catálogos simples (Categoria, Tipo, Prioridade,
 * Status, Campo Customizado, Fluxo de Status, E-mail de Status, filtros de
 * dados do Custom Reports) — ao contrário de TicketQlCompiler/TqlCompiler
 * (tickets/tarefas, com relations, datas, tags), esses catálogos só têm
 * colunas escalares (texto/booleano/data) e, no máximo, uma relation simples
 * (ex.: status em TicketStatusEmailConfig). Cada catálogo só declara seus
 * campos (ver SimpleFieldQlSchema) em vez de reimplementar
 * applyNode/applyCondition do zero.
 *
 * @phpstan-type FieldSpec array{column: string, kind: 'text'|'bool'|'select'|'relation'|'date'|'number'|'party'|'has_one_text'|'has_one_select'|'has_one_date'|'has_one_number', hasSlug?: bool, values?: array, relation?: string, roles?: array<int, string>}
 */
class SimpleFieldQlCompiler
{
    /**
     * @param  array<string, FieldSpec>  $fields
     */
    public function __construct(private readonly array $fields) {}

    /**
     * @param  array{where: ?array, order: array}  $ast
     */
    public function apply(Builder $query, array $ast): Builder
    {
        if (! empty($ast['where'])) {
            $query->where(function (Builder $q) use ($ast) {
                $this->applyNode($q, $ast['where']);
            });
        }

        foreach ($ast['order'] ?? [] as $order) {
            $spec = $this->fields[$order['field']] ?? null;
            if (! $spec) {
                throw new TqlException("Campo de ordenação inválido: '{$order['field']}'.");
            }
            $query->orderBy($spec['column'], $order['dir'] === 'desc' ? 'desc' : 'asc');
        }

        return $query;
    }

    private function applyNode(Builder $q, array $node): void
    {
        switch ($node['type']) {
            case 'and':
                $q->where(fn (Builder $s) => $this->applyNode($s, $node['left']))
                    ->where(fn (Builder $s) => $this->applyNode($s, $node['right']));

                return;

            case 'or':
                $q->where(function (Builder $s) use ($node) {
                    $s->where(fn (Builder $x) => $this->applyNode($x, $node['left']))
                        ->orWhere(fn (Builder $x) => $this->applyNode($x, $node['right']));
                });

                return;

            case 'not':
                $q->whereNot(fn (Builder $s) => $this->applyNode($s, $node['expr']));

                return;

            case 'cond':
                $this->applyCondition($q, $node['field'], $node['op'], $node['value']);

                return;

            default:
                throw new TqlException("Nó de AST desconhecido: {$node['type']}.");
        }
    }

    private function applyCondition(Builder $q, string $field, string $op, ?array $value): void
    {
        $spec = $this->fields[$field] ?? null;
        if (! $spec) {
            throw new TqlException("Campo desconhecido: '{$field}'.");
        }

        match ($spec['kind']) {
            'text' => $this->applyText($q, $spec['column'], $op, $value),
            'bool' => $this->applyBool($q, $spec['column'], $op, $value),
            'select' => $this->applySelect($q, $spec['column'], $op, $value, $spec['values'] ?? []),
            'relation' => $this->applyRelation(
                $q,
                (string) ($spec['relation'] ?? $field),
                $op,
                $value,
                $spec['hasSlug'] ?? false,
            ),
            'date' => $this->applyDate($q, $spec['column'], $op, $value),
            'number' => $this->applyNumber($q, $spec['column'], $op, $value),
            'has_one_text' => $this->applyHasOneText(
                $q,
                (string) ($spec['relation'] ?? $field),
                $spec['column'],
                $op,
                $value,
            ),
            'has_one_select' => $this->applyHasOneSelect(
                $q,
                (string) ($spec['relation'] ?? $field),
                $spec['column'],
                $op,
                $value,
                $spec['values'] ?? [],
            ),
            'has_one_date' => $this->applyHasOneDate(
                $q,
                (string) ($spec['relation'] ?? $field),
                $spec['column'],
                $op,
                $value,
            ),
            'has_one_number' => $this->applyHasOneNumber(
                $q,
                (string) ($spec['relation'] ?? $field),
                $spec['column'],
                $op,
                $value,
            ),
            'party' => $this->applyParty(
                $q,
                $spec['roles'] ?? [],
                $op,
                $value,
                $spec['values'] ?? [],
            ),
            default => throw new TqlException("Tipo de campo desconhecido para '{$field}'."),
        };
    }

    /**
     * @param  array<int, string>  $roles
     * @param  array<int, mixed>  $options
     */
    private function applyParty(Builder $q, array $roles, string $op, ?array $value, array $options): void
    {
        if ($roles === []) {
            throw new TqlException('Campo party sem papéis configurados.');
        }

        if ($op === 'IS EMPTY') {
            $q->whereDoesntHave('parties', fn (Builder $sub) => $sub->whereIn('role', $roles));

            return;
        }

        if ($op === 'IS NOT EMPTY') {
            $q->whereHas('parties', fn (Builder $sub) => $sub->whereIn('role', $roles));

            return;
        }

        $values = array_map(
            fn ($v) => $this->resolveSelectValue((string) $v, $options),
            $this->list($value),
        );

        $matcher = function (Builder $sub) use ($roles, $values) {
            $sub->whereIn('role', $roles)
                ->whereIn('partner_id', $values);
        };

        match ($op) {
            '=', 'IN' => $q->whereHas('parties', $matcher),
            '!=', 'NOT IN' => $q->whereDoesntHave('parties', $matcher),
            default => throw new TqlException("Operador '{$op}' inválido para party."),
        };
    }

    private function applyText(Builder $q, string $col, string $op, ?array $value): void
    {
        if ($op === 'IS EMPTY') {
            $this->applyNullOrBlank($q, $col);

            return;
        }
        if ($op === 'IS NOT EMPTY') {
            $this->applyNotNullOrBlank($q, $col);

            return;
        }

        $v = $this->escapeLike((string) $this->scalar($value));
        match ($op) {
            '=' => $q->where($col, '=', $v),
            '!=' => $q->where($col, '!=', $v),
            '~' => $q->where($col, 'like', "%{$v}%"),
            '!~' => $q->where($col, 'not like', "%{$v}%"),
            '^' => $q->where($col, 'like', "{$v}%"),
            '$' => $q->where($col, 'like', "%{$v}"),
            default => throw new TqlException("Operador '{$op}' inválido para campo de texto '{$col}'."),
        };
    }

    private function applyNumber(Builder $q, string $col, string $op, ?array $value): void
    {
        if ($op === 'IS EMPTY') {
            $q->whereNull($col);

            return;
        }
        if ($op === 'IS NOT EMPTY') {
            $q->whereNotNull($col);

            return;
        }
        if ($op === 'BETWEEN') {
            [$min, $max] = $this->betweenScalars($value);
            $q->whereBetween($col, [(float) $min, (float) $max]);

            return;
        }

        $v = (float) $this->scalar($value);
        match ($op) {
            '=' => $q->where($col, '=', $v),
            '!=' => $q->where($col, '!=', $v),
            '>' => $q->where($col, '>', $v),
            '<' => $q->where($col, '<', $v),
            '>=' => $q->where($col, '>=', $v),
            '<=' => $q->where($col, '<=', $v),
            default => throw new TqlException("Operador '{$op}' inválido para campo numérico '{$col}'."),
        };
    }

    private function applyBool(Builder $q, string $col, string $op, ?array $value): void
    {
        $v = strtolower((string) $this->scalar($value));
        $bool = in_array($v, ['true', '1', 'yes', 'sim'], true);
        match ($op) {
            '=' => $q->where($col, $bool),
            '!=' => $q->where($col, ! $bool),
            default => throw new TqlException("Operador '{$op}' inválido para '{$col}'."),
        };
    }

    private function applySelect(Builder $q, string $col, string $op, ?array $value, array $options): void
    {
        if ($op === 'IS EMPTY') {
            $q->where(function (Builder $sub) use ($col) {
                $sub->whereNull($col)->orWhere($col, '');
            });

            return;
        }
        if ($op === 'IS NOT EMPTY') {
            $q->whereNotNull($col)->where($col, '!=', '');

            return;
        }

        $values = array_map(fn ($v) => $this->resolveSelectValue((string) $v, $options), $this->list($value));
        match ($op) {
            '=', 'IN' => $q->whereIn($col, $values),
            '!=', 'NOT IN' => $q->whereNotIn($col, $values),
            default => throw new TqlException("Operador '{$op}' inválido para '{$col}'."),
        };
    }

    /**
     * Campos 'select' são backed por uma FK (ex.: customer_id) e comparados
     * direto contra a coluna, sem join — então o valor digitado/escolhido
     * precisa já ser o id. O FilterBuilder (componente compartilhado com
     * Automações/Tarefas) monta as opções de um campo 'select' a partir de
     * pares {id, name} e manda o NOME como valor do TQL por padrão (assim
     * como TicketQlCompiler/applyRelation() já aceitam, casando por nome via
     * whereHas) — sem essa resolução, um filtro tipo `customer = "Empresa X"`
     * batia contra customer_id literalmente e nunca encontrava nada.
     * Resolve por id exato ou nome (case-insensitive); se não achar
     * correspondência, mantém o valor como veio (campos sem catálogo de
     * pares id/name, ex. 'channel': ['web','email',...], já são o próprio
     * valor da coluna).
     *
     * @param  array<int, mixed>  $options
     */
    private function resolveSelectValue(string $value, array $options): string
    {
        foreach ($options as $option) {
            if (is_array($option) && isset($option['id'])) {
                if ((string) $option['id'] === $value) {
                    return (string) $option['id'];
                }
                if (isset($option['name']) && mb_strtolower((string) $option['name']) === mb_strtolower($value)) {
                    return (string) $option['id'];
                }
            }
        }

        return $value;
    }

    private function applyDate(Builder $q, string $col, string $op, ?array $value): void
    {
        if ($op === 'IS EMPTY') {
            $q->whereNull($col);

            return;
        }
        if ($op === 'IS NOT EMPTY') {
            $q->whereNotNull($col);

            return;
        }
        if ($op === 'BETWEEN') {
            [$start, $end] = $this->betweenDates($value);
            $q->whereBetween($col, [$start, $end]);

            return;
        }

        if ($op === 'IN MONTH') {
            $month = TqlMonthValue::fromTqlValue($value);
            $q->whereNotNull($col)->whereMonth($col, $month);

            return;
        }

        $date = $this->date($value);
        match ($op) {
            '=', '!=', '>', '<', '>=', '<=' => $q->where($col, $op, $date),
            default => throw new TqlException("Operador '{$op}' inválido para data '{$col}'."),
        };
    }

    /**
     * Filtro textual em coluna de relação HasOne (ex.: endereco.city).
     */
    private function applyHasOneText(Builder $q, string $relation, string $col, string $op, ?array $value): void
    {
        if ($op === 'IS EMPTY') {
            $q->where(function (Builder $outer) use ($relation, $col) {
                $outer->whereDoesntHave($relation)
                    ->orWhereHas($relation, fn (Builder $sub) => $this->applyNullOrBlank($sub, $col));
            });

            return;
        }

        if ($op === 'IS NOT EMPTY') {
            $q->whereHas($relation, fn (Builder $sub) => $this->applyNotNullOrBlank($sub, $col));

            return;
        }

        $q->whereHas($relation, function (Builder $sub) use ($col, $op, $value) {
            $this->applyText($sub, $col, $op, $value);
        });
    }

    /**
     * @param  array<int, mixed>  $options
     */
    private function applyHasOneSelect(Builder $q, string $relation, string $col, string $op, ?array $value, array $options): void
    {
        if ($op === 'IS EMPTY') {
            $q->where(function (Builder $outer) use ($relation, $col) {
                $outer->whereDoesntHave($relation)
                    ->orWhereHas($relation, function (Builder $sub) use ($col) {
                        $sub->where(function (Builder $w) use ($col) {
                            $w->whereNull($col)->orWhere($col, '');
                        });
                    });
            });

            return;
        }

        if ($op === 'IS NOT EMPTY') {
            $q->whereHas($relation, fn (Builder $sub) => $sub->whereNotNull($col)->where($col, '!=', ''));

            return;
        }

        $q->whereHas($relation, function (Builder $sub) use ($col, $op, $value, $options) {
            $this->applySelect($sub, $col, $op, $value, $options);
        });
    }

    private function applyHasOneDate(Builder $q, string $relation, string $col, string $op, ?array $value): void
    {
        if ($op === 'IS EMPTY') {
            $q->where(function (Builder $outer) use ($relation, $col) {
                $outer->whereDoesntHave($relation)
                    ->orWhereHas($relation, fn (Builder $sub) => $sub->whereNull($col));
            });

            return;
        }

        if ($op === 'IS NOT EMPTY') {
            $q->whereHas($relation, fn (Builder $sub) => $sub->whereNotNull($col));

            return;
        }

        $q->whereHas($relation, function (Builder $sub) use ($col, $op, $value) {
            $this->applyDate($sub, $col, $op, $value);
        });
    }

    private function applyHasOneNumber(Builder $q, string $relation, string $col, string $op, ?array $value): void
    {
        if ($op === 'IS EMPTY') {
            $q->where(function (Builder $outer) use ($relation, $col) {
                $outer->whereDoesntHave($relation)
                    ->orWhereHas($relation, fn (Builder $sub) => $sub->whereNull($col));
            });

            return;
        }

        if ($op === 'IS NOT EMPTY') {
            $q->whereHas($relation, fn (Builder $sub) => $sub->whereNotNull($col));

            return;
        }

        $q->whereHas($relation, function (Builder $sub) use ($col, $op, $value) {
            $this->applyNumber($sub, $col, $op, $value);
        });
    }

    /**
     * Relation belongsTo simples (ex.: status em TicketStatusEmailConfig),
     * casada por id, nome (case-insensitive) ou slug — mesmo critério de
     * TicketQlCompiler::applyRelationName().
     */
    private function applyRelation(Builder $q, string $relation, string $op, ?array $value, bool $hasSlug): void
    {
        if ($op === 'IS EMPTY') {
            $q->whereDoesntHave($relation);

            return;
        }
        if ($op === 'IS NOT EMPTY') {
            $q->whereHas($relation);

            return;
        }

        $values = $this->list($value);
        $matcher = function ($sub) use ($values, $hasSlug) {
            $sub->where(function ($w) use ($values, $hasSlug) {
                foreach ($values as $v) {
                    $w->orWhere('id', $v)
                        ->orWhereRaw('LOWER(name) = ?', [mb_strtolower((string) $v)]);
                    if ($hasSlug) {
                        $w->orWhere('slug', Str::slug((string) $v));
                    }
                }
            });
        };

        match ($op) {
            '=', 'IN' => $q->whereHas($relation, $matcher),
            '!=', 'NOT IN' => $q->whereDoesntHave($relation, $matcher),
            default => throw new TqlException("Operador '{$op}' inválido para '{$relation}'."),
        };
    }

    private function scalar(?array $node): mixed
    {
        if ($node === null) {
            throw new TqlException('Valor ausente.');
        }
        if ($node['kind'] === 'string' || $node['kind'] === 'number') {
            return $node['value'];
        }
        if ($node['kind'] === 'func') {
            // Só funções de data fazem sentido fora de um campo 'date' — reaproveita
            // date() pra que `campo = last30days()` e um scalar cru se comportem igual.
            return $this->date($node);
        }

        throw new TqlException('Lista não permitida neste contexto.');
    }

    /**
     * Resolve um nó de valor pra uma data. Nós 'func' usam uma lista fixa de
     * funções sem argumento (a gramática do TQL só permite IDENT '(' ')', sem
     * parâmetros) — cobre os atalhos de data relativa que existiam no antigo
     * filtro de relatórios (hoje/ontem/últimos N dias) sem precisar de sintaxe
     * nova. Outros nós viram string e são parseados como data.
     */
    private function date(?array $node): Carbon
    {
        if ($node === null) {
            throw new TqlException('Valor de data ausente.');
        }

        if ($node['kind'] === 'func') {
            return match ($node['name']) {
                'now' => Carbon::now(),
                'today' => Carbon::now()->startOfDay(),
                'endofday' => Carbon::now()->endOfDay(),
                'yesterday' => Carbon::yesterday()->startOfDay(),
                'startofweek' => Carbon::now()->startOfWeek(),
                'startofmonth' => Carbon::now()->startOfMonth(),
                'last7days' => Carbon::now()->subDays(7),
                'last30days' => Carbon::now()->subDays(30),
                'last90days' => Carbon::now()->subDays(90),
                default => throw new TqlException("Função de data inválida: '{$node['name']}()'."),
            };
        }

        if ($node['kind'] !== 'string' && $node['kind'] !== 'number') {
            throw new TqlException('Lista não permitida neste contexto.');
        }

        try {
            return Carbon::parse((string) $node['value']);
        } catch (\Throwable) {
            throw new TqlException('Data inválida na consulta.');
        }
    }

    /**
     * @return array<int, mixed>
     */
    private function list(?array $node): array
    {
        if ($node === null) {
            throw new TqlException('Valor ausente.');
        }
        if ($node['kind'] === 'list') {
            return array_map(fn ($item) => $this->scalar($item), $node['items']);
        }

        return [$this->scalar($node)];
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    private function applyNullOrBlank(Builder $q, string $col): void
    {
        $q->where(function (Builder $sub) use ($col) {
            $sub->whereNull($col)
                ->orWhere($col, '')
                ->orWhereRaw("TRIM(COALESCE({$col}, '')) = ''");
        });
    }

    private function applyNotNullOrBlank(Builder $q, string $col): void
    {
        $q->whereNotNull($col)
            ->where($col, '!=', '')
            ->whereRaw("TRIM({$col}) != ''");
    }

    /**
     * @return array{0: mixed, 1: mixed}
     */
    private function betweenScalars(?array $value): array
    {
        if ($value === null || ($value['kind'] ?? null) !== 'list') {
            throw new TqlException('BETWEEN exige uma lista com dois valores.');
        }

        $items = $value['items'] ?? [];
        if (count($items) !== 2) {
            throw new TqlException('BETWEEN exige exatamente dois valores.');
        }

        return [
            $this->scalar($items[0]),
            $this->scalar($items[1]),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function betweenDates(?array $value): array
    {
        [$startRaw, $endRaw] = $this->betweenScalars($value);

        $start = Carbon::parse((string) $startRaw)->startOfDay();
        $end = Carbon::parse((string) $endRaw)->endOfDay();

        if ($start->greaterThan($end)) {
            throw new TqlException('BETWEEN: a data inicial não pode ser posterior à final.');
        }

        return [$start, $end];
    }
}
