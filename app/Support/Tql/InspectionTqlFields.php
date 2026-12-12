<?php

namespace App\Support\Tql;

class InspectionTqlFields
{
    public static function definitions(): array
    {
        return [
            'status' => ['column' => 'status', 'kind' => 'select'],
            'returnEntry' => ['column' => 'return_id', 'kind' => 'relation'],
            'asset' => ['column' => 'asset_id', 'kind' => 'relation'],
            'inspector' => ['column' => 'inspector_id', 'kind' => 'relation'],
            'inspected_at' => ['column' => 'inspected_at', 'kind' => 'date'],
            'notes' => ['column' => 'notes', 'kind' => 'text'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'status' => 'Situação',
            'returnEntry' => 'Devolução',
            'asset' => 'Bem',
            'inspector' => 'Inspetor',
            'inspected_at' => 'Inspecionado em',
            'notes' => 'Observações',
            'created_at' => 'Cadastrado em',
        ];
    }
}
