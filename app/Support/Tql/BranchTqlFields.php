<?php

namespace App\Support\Tql;

class BranchTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'trade_name' => ['column' => 'trade_name', 'kind' => 'text'],
            'document' => ['column' => 'document', 'kind' => 'text'],
            'email' => ['column' => 'email', 'kind' => 'text'],
            'phone' => ['column' => 'phone', 'kind' => 'text'],
            'is_main' => ['column' => 'is_main', 'kind' => 'bool'],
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
            'name' => 'Razão social',
            'trade_name' => 'Nome fantasia',
            'document' => 'CNPJ',
            'email' => 'E-mail',
            'phone' => 'Telefone',
            'is_main' => 'Matriz',
            'active' => 'Ativa',
            'created_at' => 'Cadastrado em',
        ];
    }
}
