<?php

namespace App\Support\Tql;

class TaxGroupTqlFields
{
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'description' => ['column' => 'description', 'kind' => 'text'],
            'is_default' => ['column' => 'is_default', 'kind' => 'bool'],
            'active' => ['column' => 'active', 'kind' => 'bool'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'name' => 'Nome',
            'description' => 'Descrição',
            'is_default' => 'Padrão',
            'active' => 'Situação',
            'created_at' => 'Cadastrado em',
        ];
    }
}
