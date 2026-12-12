<?php

namespace App\Support\Tql;

use App\Enums\StockMovementTrack;

class StockMovementTqlFields
{
    public static function definitions(): array
    {
        return [
            'track' => [
                'column' => 'track',
                'kind' => 'select',
                'values' => collect(StockMovementTrack::cases())
                    ->map(fn (StockMovementTrack $track) => ['id' => $track->value, 'name' => $track->label()])
                    ->all(),
            ],
            'type' => ['column' => 'type', 'kind' => 'select'],
            'product' => ['column' => 'product_id', 'kind' => 'relation'],
            'asset' => ['column' => 'asset_id', 'kind' => 'relation'],
            'warehouse' => ['column' => 'warehouse_id', 'kind' => 'relation'],
            'destinationWarehouse' => ['column' => 'destination_warehouse_id', 'kind' => 'relation'],
            'quantity' => ['column' => 'quantity', 'kind' => 'number'],
            'balance_after' => ['column' => 'balance_after', 'kind' => 'number'],
            'notes' => ['column' => 'notes', 'kind' => 'text'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'track' => 'Pool',
            'type' => 'Tipo',
            'product' => 'Produto',
            'asset' => 'Bem',
            'warehouse' => 'Depósito',
            'destinationWarehouse' => 'Depósito destino',
            'quantity' => 'Quantidade',
            'balance_after' => 'Saldo após',
            'notes' => 'Observação',
            'created_at' => 'Data',
        ];
    }
}
