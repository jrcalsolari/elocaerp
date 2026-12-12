<?php

namespace App\Support\Tql;

final class ProductLabelTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'paper_preset' => ['column' => 'paper_preset', 'kind' => 'text'],
            'active' => ['column' => 'active', 'kind' => 'bool'],
            'is_default' => ['column' => 'is_default', 'kind' => 'bool'],
            'columns' => ['column' => 'columns', 'kind' => 'number'],
            'rows' => ['column' => 'rows', 'kind' => 'number'],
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
            'paper_preset' => 'Papel',
            'active' => 'Ativo',
            'is_default' => 'Padrão',
            'columns' => 'Colunas',
            'rows' => 'Linhas',
            'created_at' => 'Cadastrado em',
        ];
    }
}
