<?php

namespace App\Support\Tql;

class ReturnEntryTqlFields
{
    public static function definitions(): array
    {
        return [
            'status' => ['column' => 'status', 'kind' => 'select'],
            'document' => ['column' => 'origin_document_id', 'kind' => 'relation'],
            'shipment' => ['column' => 'predecessor_id', 'kind' => 'relation'],
            'warehouse' => ['column' => 'warehouse_id', 'kind' => 'relation'],
            'returned_at' => ['column' => 'occurred_at', 'kind' => 'date'],
            'notes' => ['column' => 'notes', 'kind' => 'text'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'status' => 'Situação',
            'document' => 'Documento',
            'shipment' => 'Envio',
            'warehouse' => 'Depósito',
            'returned_at' => 'Devolvido em',
            'notes' => 'Observações',
            'created_at' => 'Cadastrado em',
        ];
    }
}
