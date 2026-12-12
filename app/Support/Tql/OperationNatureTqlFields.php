<?php

namespace App\Support\Tql;

use App\Models\OperationNature;

class OperationNatureTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'pattern' => [
                'column' => 'pattern',
                'kind' => 'select',
                'values' => collect(OperationNature::PATTERN_LABELS)
                    ->map(fn (string $label, string $id) => ['id' => $id, 'name' => $label])
                    ->values()
                    ->all(),
            ],
            'direction' => [
                'column' => 'direction',
                'kind' => 'select',
                'values' => collect(OperationNature::DIRECTION_LABELS)
                    ->map(fn (string $label, string $id) => ['id' => $id, 'name' => $label])
                    ->values()
                    ->all(),
            ],
            'tax_group_id' => ['column' => 'tax_group_id', 'kind' => 'select'],
            'active' => ['column' => 'active', 'kind' => 'bool'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'name' => 'Nome',
            'pattern' => 'Padrão',
            'direction' => 'Direção',
            'tax_group_id' => 'Grupo tributário',
            'active' => 'Situação',
            'created_at' => 'Cadastrado em',
        ];
    }
}
