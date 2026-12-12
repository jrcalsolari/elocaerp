<?php

namespace App\Construtor\Catalog\Operations;

use App\Construtor\Catalog\Contracts\OperationHandler;
use App\Construtor\Catalog\OperationDefinition;
use App\Construtor\Runtime\FilterApplier;
use App\Models\Product;
use App\Models\User;
use App\Support\Api\ApiLabelPresenter;
use App\Support\Tql\ProductTqlFields;

class ProductsListOperation implements OperationHandler
{
    public static function definition(): OperationDefinition
    {
        return OperationDefinition::query(
            operation: 'products.list',
            description: 'Lista produtos e equipamentos do catálogo',
            handler: self::class,
            permission: 'products.view',
            filters: ['name', 'sku', 'status', 'sale_price', 'created_at'],
            responseFields: [
                'id' => 'uuid',
                'name' => 'string',
                'sku' => 'string',
                'sale_price' => 'decimal',
                'status' => 'string',
                'status_label' => 'string',
            ],
        );
    }

    public function execute(User $user, array $filters = [], array $params = [], int $page = 1, int $perPage = 15): array
    {
        $query = Product::query()
            ->catalogProducts()
            ->orderBy('name');

        FilterApplier::apply($query, $filters, ProductTqlFields::definitions());

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => collect($paginator->items())->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'sale_price' => $product->sale_price,
                ...app(ApiLabelPresenter::class)->forProduct($product),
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
