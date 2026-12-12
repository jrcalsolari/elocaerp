<?php

namespace App\Ai\Tools\PriceTables\Concerns;

use App\Models\Product;
use App\Support\UniqueKeyNormalizer;

trait ResolvesPriceTableItems
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{items: array<int, array<string, mixed>>, unresolved: array<int, string>}
     */
    protected function resolveItems(array $items): array
    {
        $resolved = [];
        $unresolved = [];

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $productId = $item['product_id'] ?? null;

            if ((! is_string($productId) || $productId === '') && isset($item['sku'])) {
                $sku = UniqueKeyNormalizer::normalizeSku((string) $item['sku']);
                $product = Product::query()->where('sku_key', $sku)->first()
                    ?? Product::query()->where('sku', $item['sku'])->first();

                if ($product) {
                    $productId = $product->id;
                } else {
                    $unresolved[] = "Produto não encontrado para SKU: {$item['sku']} (item ".($index + 1).')';

                    continue;
                }
            }

            if (! is_string($productId) || $productId === '') {
                $unresolved[] = 'Item '.($index + 1).': informe product_id ou sku';

                continue;
            }

            $resolved[] = [
                'product_id' => $productId,
                'unit_price' => $item['unit_price'] ?? null,
                'min_quantity' => $item['min_quantity'] ?? null,
                'periods' => $item['periods'] ?? [],
            ];
        }

        return [
            'items' => $resolved,
            'unresolved' => $unresolved,
        ];
    }
}
