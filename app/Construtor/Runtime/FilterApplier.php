<?php

namespace App\Construtor\Runtime;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class FilterApplier
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public static function apply(Builder $query, array $filters, array $fieldMap): Builder
    {
        foreach ($filters as $field => $definition) {
            if (! is_array($definition)) {
                continue;
            }

            $column = $fieldMap[$field]['column'] ?? $field;
            $operator = $definition['operator'] ?? 'eq';
            $value = $definition['value'] ?? null;

            match ($operator) {
                'eq' => $query->where($column, $value),
                'neq' => $query->where($column, '!=', $value),
                'gt' => $query->where($column, '>', $value),
                'gte' => $query->where($column, '>=', $value),
                'lt' => $query->where($column, '<', $value),
                'lte' => $query->where($column, '<=', $value),
                'contains' => $query->where($column, 'like', '%'.$value.'%'),
                'next_days' => $query->whereBetween($column, [
                    Carbon::today()->toDateString(),
                    Carbon::today()->addDays((int) $value)->toDateString(),
                ]),
                'last_days' => $query->whereBetween($column, [
                    Carbon::today()->subDays((int) $value)->toDateString(),
                    Carbon::today()->toDateString(),
                ]),
                default => null,
            };
        }

        return $query;
    }
}
