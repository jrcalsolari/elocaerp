<?php

namespace App\Support\Tql;

class FieldAbsenceTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'technician' => ['column' => 'field_technician_id', 'kind' => 'relation'],
            'starts_at' => ['column' => 'starts_at', 'kind' => 'date'],
            'ends_at' => ['column' => 'ends_at', 'kind' => 'date'],
            'reason' => ['column' => 'reason', 'kind' => 'text'],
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
            'technician' => 'Colaborador',
            'starts_at' => 'Início',
            'ends_at' => 'Fim',
            'reason' => 'Motivo',
            'created_at' => 'Cadastrado em',
            'updated_at' => 'Atualizado em',
        ];
    }
}
