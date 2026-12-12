<?php

namespace App\Support\Tql;

class FieldRecurrenceTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'partner' => ['column' => 'partner_id', 'kind' => 'relation'],
            'activityType' => ['column' => 'field_activity_type_id', 'kind' => 'relation'],
            'next_run_on' => ['column' => 'next_run_on', 'kind' => 'date'],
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
            'partner' => 'Cliente',
            'activityType' => 'Tipo de atividade',
            'next_run_on' => 'Próxima execução',
            'archived_at' => 'Arquivado em',
            'created_at' => 'Cadastrado em',
            'updated_at' => 'Atualizado em',
        ];
    }
}
