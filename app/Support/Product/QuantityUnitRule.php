<?php

namespace App\Support\Product;

use App\Models\Product;
use App\Models\ProductUnit;

/**
 * QA2-X-012: produto cuja unidade é inteira (UN, PC, CX… — `product_units.fractional_quantity = false`) não aceita
 * quantidade fracionada em documento (venda, orçamento, locação). Serviço e unidade fora do cadastro não são
 * restringidos.
 */
class QuantityUnitRule
{
    /**
     * @param  array<int|string, mixed>  $items
     * @return array<string, string> erros por campo (`items.{i}.quantity`)
     */
    public static function violations(array $items): array
    {
        $productIds = collect($items)
            ->filter(fn ($item) => is_array($item) && filled($item['product_id'] ?? null) && self::isFractional($item['quantity'] ?? null))
            ->pluck('product_id')
            ->unique()
            ->values()
            ->all();

        if ($productIds === []) {
            return [];
        }

        $products = Product::query()->whereIn('id', $productIds)->get(['id', 'name', 'unit', 'is_service'])->keyBy('id');
        $integerUnits = ProductUnit::query()
            ->where('fractional_quantity', false)
            ->pluck('code')
            ->map(fn ($code) => mb_strtoupper((string) $code))
            ->flip();

        $errors = [];

        foreach ($items as $index => $item) {
            if (! is_array($item) || ! self::isFractional($item['quantity'] ?? null)) {
                continue;
            }

            $product = $products->get((string) ($item['product_id'] ?? ''));

            if ($product === null || $product->is_service) {
                continue;
            }

            $unit = mb_strtoupper((string) ($product->unit ?: 'UN'));

            if (! $integerUnits->has($unit)) {
                continue;
            }

            $errors["items.{$index}.quantity"] = "A unidade {$unit} de \"{$product->name}\" aceita só quantidade inteira.";
        }

        return $errors;
    }

    private static function isFractional(mixed $quantity): bool
    {
        if (! is_numeric($quantity)) {
            return false;
        }

        return abs((float) $quantity - round((float) $quantity)) > 0.000001;
    }
}
