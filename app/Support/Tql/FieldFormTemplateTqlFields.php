<?php

namespace App\Support\Tql;

class FieldFormTemplateTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'archived_at' => ['column' => 'archived_at', 'kind' => 'date'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
            'updated_at' => ['column' => 'updated_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'name' => 'Nome',
            'archived_at' => 'Arquivado em',
            'created_at' => 'Cadastrado em',
            'updated_at' => 'Atualizado em',
        ];
    }
}
