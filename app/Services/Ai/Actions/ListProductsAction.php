<?php

namespace App\Services\Ai\Actions;

use App\Models\Product;

class ListProductsAction
{
    public function execute(array $params = []): mixed
    {
        $query = Product::query()->orderBy('name');

        if (! empty($params['search'])) {
            $search = (string) $params['search'];
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        return $query
            ->limit((int) ($params['limit'] ?? 20))
            ->get(['id', 'name', 'sku', 'sale_price', 'status'])
            ->toArray();
    }
}
