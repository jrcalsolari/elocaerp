<?php

namespace App\Support\Tql;

class PdvScaleTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'model' => ['column' => 'model', 'kind' => 'text'],
            'protocol' => ['column' => 'protocol', 'kind' => 'text'],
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
            'model' => 'Modelo',
            'protocol' => 'Protocolo',
            'active' => 'Ativo',
            'created_at' => 'Cadastrado em',
        ];
    }
}
