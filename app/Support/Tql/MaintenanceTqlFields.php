<?php

namespace App\Support\Tql;

class MaintenanceTqlFields
{
    public static function definitions(): array
    {
        return [
            'type' => ['column' => 'type', 'kind' => 'text'],
            'status' => ['column' => 'status', 'kind' => 'select'],
            'description' => ['column' => 'description', 'kind' => 'text'],
            'cost' => ['column' => 'cost', 'kind' => 'number'],
            'asset' => ['column' => 'asset_id', 'kind' => 'relation'],
            'inspection' => ['column' => 'inspection_id', 'kind' => 'relation'],
            'started_at' => ['column' => 'started_at', 'kind' => 'date'],
            'completed_at' => ['column' => 'completed_at', 'kind' => 'date'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'type' => 'Tipo',
            'status' => 'Situação',
            'description' => 'Descrição',
            'cost' => 'Custo',
            'asset' => 'Bem',
            'inspection' => 'Inspeção',
            'started_at' => 'Início',
            'completed_at' => 'Conclusão',
            'created_at' => 'Cadastrado em',
        ];
    }
}
