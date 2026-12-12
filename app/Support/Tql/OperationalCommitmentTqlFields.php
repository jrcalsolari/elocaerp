<?php

namespace App\Support\Tql;

class OperationalCommitmentTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'status' => ['column' => 'status', 'kind' => 'select'],
            'commitment_type' => ['column' => 'commitment_type', 'kind' => 'select'],
            'availability_type' => ['column' => 'availability_type', 'kind' => 'select'],
            'document' => ['column' => 'commercial_document_id', 'kind' => 'relation'],
            'product' => ['column' => 'product_id', 'kind' => 'relation'],
            'asset' => ['column' => 'asset_id', 'kind' => 'relation'],
            'start_date' => ['column' => 'start_date', 'kind' => 'date'],
            'end_date' => ['column' => 'end_date', 'kind' => 'date'],
            'quantity' => ['column' => 'quantity', 'kind' => 'number'],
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
            'commitment_type' => 'Tipo',
            'availability_type' => 'Disponibilidade',
            'document' => 'Locação',
            'product' => 'Produto',
            'asset' => 'Bem',
            'start_date' => 'Início',
            'end_date' => 'Término',
            'quantity' => 'Quantidade',
            'created_at' => 'Cadastrado em',
        ];
    }
}
