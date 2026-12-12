<?php

namespace App\Support;

use App\Enums\ControlMode;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

class ProductStockRules
{
    public static function hasRentalFleet(Product $product): bool
    {
        if ($product->is_service || ! ($product->rental_enabled ?? true)) {
            return false;
        }

        return $product->control_mode === ControlMode::Serialized;
    }

    public static function eligibleForEquipmentCatalog(Product $product): bool
    {
        if ($product->is_service) {
            return false;
        }

        return $product->control_mode === ControlMode::Serialized;
    }

    public static function hasSaleQuantityStock(Product $product): bool
    {
        if ($product->is_service || ! ($product->sale_enabled ?? true)) {
            return false;
        }

        if ($product->control_mode === ControlMode::QuantityTracked) {
            return $product->tracks_stock !== false;
        }

        return $product->control_mode === ControlMode::Serialized;
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public static function constrainSaleQuantityStock(Builder $query): Builder
    {
        return $query
            ->where('is_service', false)
            ->where(function (Builder $sale): void {
                $sale->where('sale_enabled', true)->orWhereNull('sale_enabled');
            })
            ->where(function (Builder $mode): void {
                $mode->where(function (Builder $quantity): void {
                    $quantity->where('control_mode', ControlMode::QuantityTracked->value)
                        ->where(function (Builder $tracks): void {
                            $tracks->where('tracks_stock', true)->orWhereNull('tracks_stock');
                        });
                })->orWhere('control_mode', ControlMode::Serialized->value);
            });
    }

    public static function isHybrid(Product $product): bool
    {
        return self::hasRentalFleet($product) && self::hasSaleQuantityStock($product);
    }

    public static function tracksPhysicalStock(Product $product): bool
    {
        return self::hasRentalFleet($product) || self::hasSaleQuantityStock($product);
    }

    public static function isSerialized(Product $product): bool
    {
        return $product->control_mode === ControlMode::Serialized;
    }

    public static function preventsNegativeShipmentStock(Product $product): bool
    {
        if ($product->is_service) {
            return false;
        }

        if ($product->control_mode === ControlMode::QuantityTracked) {
            return $product->tracks_stock !== false;
        }

        return false;
    }
}
