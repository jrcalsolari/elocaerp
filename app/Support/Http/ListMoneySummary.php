<?php

namespace App\Support\Http;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ListMoneySummary
{
    /**
     * Totais das colunas monetárias no conjunto filtrado (todas as páginas).
     *
     * @param  array<string, string>  $columns  coluna => rótulo
     * @return array{
     *     count: int,
     *     count_label: string,
     *     columns: array<string, array{label: string, value: float}>
     * }
     */
    public static function make(Builder $query, array $columns, string $countLabel = 'registros'): array
    {
        $model = $query->getModel();
        $table = $model->getTable();
        $primaryKey = $model->getKeyName();

        self::assertSafeIdentifier($table);
        self::assertSafeIdentifier($primaryKey);

        $idsQuery = (clone $query)->select("{$table}.{$primaryKey}")->reorder();
        $grammar = $query->getQuery()->getGrammar();

        $aggregates = ['count(*) as agg_count'];

        foreach (array_keys($columns) as $column) {
            self::assertSafeIdentifier($column);
            $qualified = $grammar->wrap("{$table}.{$column}");
            $alias = $grammar->wrap($column);
            $aggregates[] = "coalesce(sum({$qualified}), 0) as {$alias}";
        }

        $row = DB::query()
            ->fromSub($idsQuery->toBase(), 'list_money_ids')
            ->join($table, "list_money_ids.{$primaryKey}", '=', "{$table}.{$primaryKey}")
            ->selectRaw(implode(', ', $aggregates))
            ->first();

        $mapped = [];

        foreach ($columns as $column => $label) {
            $mapped[$column] = [
                'label' => $label,
                'value' => (float) ($row?->{$column} ?? 0),
            ];
        }

        return [
            'count' => (int) ($row?->agg_count ?? 0),
            'count_label' => $countLabel,
            'columns' => $mapped,
        ];
    }

    private static function assertSafeIdentifier(string $value): void
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $value)) {
            throw new InvalidArgumentException("Identificador inválido para totalização: {$value}");
        }
    }
}
