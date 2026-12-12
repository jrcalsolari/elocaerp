<?php

namespace App\Support\Tql;

class FieldExpenseTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'status' => ['column' => 'status', 'kind' => 'select'],
            'amount' => ['column' => 'amount', 'kind' => 'number'],
            'description' => ['column' => 'description', 'kind' => 'text'],
            'technician' => ['column' => 'field_technician_id', 'kind' => 'relation'],
            'visit' => ['column' => 'field_visit_id', 'kind' => 'relation'],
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
            'status' => 'Situação',
            'amount' => 'Valor',
            'description' => 'Descrição',
            'technician' => 'Colaborador',
            'visit' => 'Visita',
            'created_at' => 'Cadastrado em',
            'updated_at' => 'Atualizado em',
        ];
    }
}
