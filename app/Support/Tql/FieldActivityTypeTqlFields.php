<?php

namespace App\Support\Tql;

class FieldActivityTypeTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'color' => ['column' => 'color', 'kind' => 'text'],
            'default_duration_minutes' => ['column' => 'default_duration_minutes', 'kind' => 'number'],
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
            'color' => 'Cor',
            'default_duration_minutes' => 'Duração (min)',
            'archived_at' => 'Arquivado em',
            'created_at' => 'Cadastrado em',
            'updated_at' => 'Atualizado em',
        ];
    }
}
