<?php

namespace App\Support\Tql;

class TenantTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'trade_name' => ['column' => 'trade_name', 'kind' => 'text'],
            'id' => ['column' => 'id', 'kind' => 'text'],
            'person_type' => ['column' => 'person_type', 'kind' => 'select'],
            'document' => ['column' => 'document', 'kind' => 'text'],
            'email' => ['column' => 'email', 'kind' => 'text'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
            'provision_status' => ['column' => 'provision_status', 'kind' => 'select'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'name' => 'Razão social / Nome',
            'trade_name' => 'Nome fantasia',
            'id' => 'Identificador',
            'person_type' => 'Tipo de pessoa',
            'document' => 'CPF/CNPJ',
            'email' => 'E-mail',
            'created_at' => 'Cadastrado em',
            'provision_status' => 'Situação da criação',
        ];
    }
}
