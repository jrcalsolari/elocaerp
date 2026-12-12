<?php

namespace App\Support\Tql;

class ShipmentTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'status' => ['column' => 'status', 'kind' => 'select'],
            'document' => ['column' => 'origin_document_id', 'kind' => 'relation'],
            'warehouse' => ['column' => 'warehouse_id', 'kind' => 'relation'],
            'branch' => ['column' => 'branch_id', 'kind' => 'relation'],
            'carrier' => ['column' => 'partner_id', 'kind' => 'party', 'roles' => ['carrier'], 'lookupEntity' => 'carriers'],
            'scheduled_date' => ['column' => 'scheduled_date', 'kind' => 'date'],
            'shipped_at' => ['column' => 'occurred_at', 'kind' => 'date'],
            'notes' => ['column' => 'notes', 'kind' => 'text'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'status' => 'Situação',
            'document' => 'Documento',
            'warehouse' => 'Depósito',
            'branch' => 'Filial',
            'carrier' => 'Transportadora',
            'scheduled_date' => 'Previsto',
            'shipped_at' => 'Enviado em',
            'notes' => 'Observações',
            'created_at' => 'Cadastrado em',
        ];
    }
}
