<?php

namespace App\Services\Commercial;

use App\Enums\PriceTablePurpose;
use App\Models\PriceTableItem;
use App\Models\Product;
use Illuminate\Support\Collection;

class PricingService
{
    public function resolvePrice(
        string $productId,
        ?string $variantId = null,
        ?string $priceTableId = null,
        ?int $days = null,
    ): float {
        if ($priceTableId) {
            $item = PriceTableItem::query()
                ->where('price_table_id', $priceTableId)
                ->where('product_id', $productId)
                ->when($variantId, fn ($q) => $q->where('product_variant_id', $variantId))
                ->with(['periods', 'priceTable:id,purpose'])
                ->first();

            if ($item) {
                $resolved = $this->resolveFromItem($item, $days);

                if ($resolved !== null) {
                    return $resolved;
                }
            }
        }

        $product = Product::query()->findOrFail($productId);

        return (float) ($product->sale_price ?? 0);
    }

    public function resolveFromItem(PriceTableItem $item, ?int $days = null): ?float
    {
        $item->loadMissing(['periods', 'priceTable']);

        if ($item->priceTable?->purpose === PriceTablePurpose::Rental && $days !== null && $days > 0) {
            $periodPrice = self::resolvePeriodPrice($item->periods, $days);

            if ($periodPrice !== null) {
                return $periodPrice;
            }
        }

        if ($item->unit_price !== null) {
            return (float) $item->unit_price;
        }

        return null;
    }

    /**
     * @param  iterable<PriceTableItemPeriod|Collection>  $periods
     */
    public static function resolvePeriodPrice(iterable $periods, int $days): ?float
    {
        $sorted = collect($periods)
            ->sortBy(fn ($period) => (int) $period->up_to_days)
            ->values();

        if ($sorted->isEmpty()) {
            return null;
        }

        $match = $sorted->first(fn ($period) => (int) $period->up_to_days >= $days);

        if ($match) {
            return (float) $match->unit_price;
        }

        return (float) $sorted->last()->unit_price;
    }

    public function defaultTableId(PriceTablePurpose $purpose): ?string
    {
        return PriceTableService::defaultForPurpose($purpose)?->id;
    }
}
