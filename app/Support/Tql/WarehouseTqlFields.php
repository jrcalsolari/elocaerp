<?php

namespace App\Support\Tql;

class WarehouseTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'code' => ['column' => 'code', 'kind' => 'text'],
            'name' => ['column' => 'name', 'kind' => 'text'],
            'branch' => ['column' => 'branch_id', 'kind' => 'relation'],
            'is_field_backpack' => ['column' => 'is_field_backpack', 'kind' => 'bool'],
            'technician' => ['column' => 'field_technician_id', 'kind' => 'relation'],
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
            'code' => 'Código',
            'name' => 'Nome',
            'branch' => 'Filial',
            'is_field_backpack' => 'Mochila de campo',
            'technician' => 'Colaborador',
            'active' => 'Ativo',
            'created_at' => 'Cadastrado em',
        ];
    }
}
