<?php

namespace App\Support\Tql;

class StockBalanceTqlFields
{
    public static function definitions(): array
    {
        return [
            'product' => ['column' => 'product_id', 'kind' => 'relation'],
            'warehouse' => ['column' => 'warehouse_id', 'kind' => 'relation'],
            'quantity' => ['column' => 'quantity', 'kind' => 'number'],
            'reserved_quantity' => ['column' => 'reserved_quantity', 'kind' => 'number'],
            'updated_at' => ['column' => 'updated_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'product' => 'Produto',
            'warehouse' => 'Depósito',
            'quantity' => 'Quantidade',
            'reserved_quantity' => 'Reservado',
            'updated_at' => 'Atualizado em',
        ];
    }
}
