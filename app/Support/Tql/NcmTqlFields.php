<?php

namespace App\Support\Tql;

class NcmTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'code' => ['column' => 'code', 'kind' => 'text'],
            'description' => ['column' => 'description', 'kind' => 'text'],
            'start_date' => ['column' => 'start_date', 'kind' => 'date'],
            'end_date' => ['column' => 'end_date', 'kind' => 'date'],
            'act_type' => ['column' => 'act_type', 'kind' => 'text'],
            'synced_at' => ['column' => 'synced_at', 'kind' => 'date'],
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
            'description' => 'Descrição',
            'start_date' => 'Início vigência',
            'end_date' => 'Fim vigência',
            'act_type' => 'Tipo ato',
            'synced_at' => 'Sincronizado em',
            'created_at' => 'Cadastrado em',
        ];
    }
}
