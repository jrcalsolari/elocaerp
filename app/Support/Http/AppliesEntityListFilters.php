<?php

namespace App\Support\Http;

use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class AppliesEntityListFilters
{
    /**
     * @param  array<string, array{column: string, kind: string, values?: array, hasSlug?: bool}>  $fields
     * @param  list<string>  $searchColumns
     * @return array{search: string, tql: string}
     */
    public static function apply(
        Builder $query,
        Request $request,
        array $fields,
        SimpleFieldQlService $tql,
        array $searchColumns = [],
        array $digitSearchColumns = [],
    ): array {
        $search = trim((string) $request->input('search', ''));
        $tqlQuery = trim((string) $request->input('tql', ''));

        if ($search !== '' && ($searchColumns !== [] || $digitSearchColumns !== [])) {
            $digits = preg_replace('/\D/', '', $search) ?? '';

            $query->where(function (Builder $q) use ($search, $searchColumns, $digits, $digitSearchColumns) {
                foreach ($searchColumns as $column) {
                    $q->orWhere($column, 'like', "%{$search}%");
                }

                if ($digits !== '' && $digitSearchColumns !== []) {
                    foreach ($digitSearchColumns as $column) {
                        if (strlen($digits) >= 11) {
                            $q->orWhere($column, $digits);
                        } else {
                            $q->orWhere($column, 'like', "%{$digits}%");
                        }
                    }
                }
            });
        }

        $tql->applySafely($query, $tqlQuery, SimpleFieldQlSchema::compilerFields($fields));

        return [
            'search' => $search,
            'tql' => $tqlQuery,
        ];
    }

    /**
     * @param  list<string>  $searchColumns
     * @return array{search: string, tql: string}
     */
    public static function applySimpleSearch(
        Builder $query,
        Request $request,
        array $searchColumns = [],
        array $digitSearchColumns = [],
    ): array {
        $search = trim((string) $request->input('search', ''));

        if ($search !== '' && ($searchColumns !== [] || $digitSearchColumns !== [])) {
            $digits = preg_replace('/\D/', '', $search) ?? '';

            $query->where(function (Builder $q) use ($search, $searchColumns, $digits, $digitSearchColumns) {
                foreach ($searchColumns as $column) {
                    $q->orWhere($column, 'like', "%{$search}%");
                }

                if ($digits !== '' && $digitSearchColumns !== []) {
                    foreach ($digitSearchColumns as $column) {
                        if (strlen($digits) >= 11) {
                            $q->orWhere($column, $digits);
                        } else {
                            $q->orWhere($column, 'like', "%{$digits}%");
                        }
                    }
                }
            });
        }

        return [
            'search' => $search,
            'tql' => '',
        ];
    }

    /**
     * @param  array<int, array{key: string, label: string, type?: string}>  $fieldConfig
     * @return array<string, array{column: string, kind: string}>
     */
    public static function lookupFieldDefinitions(array $fieldConfig): array
    {
        $fields = [];

        foreach ($fieldConfig as $field) {
            $fields[$field['key']] = [
                'column' => $field['key'],
                'kind' => ($field['type'] ?? null) === 'boolean' ? 'bool' : 'text',
            ];
        }

        $fields['active'] = ['column' => 'active', 'kind' => 'bool'];
        $fields['created_at'] = ['column' => 'created_at', 'kind' => 'date'];

        return $fields;
    }

    /**
     * @param  array<int, array{key: string, label: string}>  $fieldConfig
     * @return array<string, string>
     */
    public static function lookupFieldLabels(array $fieldConfig): array
    {
        $labels = collect($fieldConfig)->pluck('label', 'key')->all();
        $labels['active'] = 'Ativo';
        $labels['created_at'] = 'Cadastrado em';

        return $labels;
    }
}
