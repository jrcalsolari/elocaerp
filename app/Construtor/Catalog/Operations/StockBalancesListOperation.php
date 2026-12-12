<?php

namespace App\Construtor\Catalog\Operations;

use App\Construtor\Catalog\Contracts\OperationHandler;
use App\Construtor\Catalog\OperationDefinition;
use App\Construtor\Runtime\FilterApplier;
use App\Models\StockBalance;
use App\Models\User;
use App\Support\Tql\StockBalanceTqlFields;

class StockBalancesListOperation implements OperationHandler
{
    public static function definition(): OperationDefinition
    {
        return OperationDefinition::query(
            operation: 'stock.balances.list',
            description: 'Lista saldos de estoque por produto e depósito',
            handler: self::class,
            permission: 'stock.view',
            filters: ['product', 'warehouse', 'quantity', 'updated_at'],
            responseFields: [
                'id' => 'uuid',
                'product.name' => 'string',
                'warehouse.name' => 'string',
                'quantity' => 'decimal',
                'reserved_quantity' => 'decimal',
            ],
        );
    }

    public function execute(User $user, array $filters = [], array $params = [], int $page = 1, int $perPage = 15): array
    {
        $query = StockBalance::query()
            ->with(['product:id,name,sku', 'warehouse:id,name'])
            ->orderBy('product_id');

        FilterApplier::apply($query, $filters, StockBalanceTqlFields::definitions());

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => collect($paginator->items())->map(fn (StockBalance $balance) => [
                'id' => $balance->id,
                'product' => [
                    'id' => $balance->product?->id,
                    'name' => $balance->product?->name,
                    'sku' => $balance->product?->sku,
                ],
                'warehouse' => [
                    'id' => $balance->warehouse?->id,
                    'name' => $balance->warehouse?->name,
                ],
                'quantity' => $balance->quantity,
                'reserved_quantity' => $balance->reserved_quantity,
            ])->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
