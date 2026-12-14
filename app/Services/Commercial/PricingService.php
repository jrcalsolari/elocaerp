<?php

namespace App\Services\Commercial;

use App\Enums\PriceTablePurpose;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PricingService
{
    public function resolvePrice(
        string $productId,
        ?string $variantId = null,
        ?string $priceTableId = null,
        ?int $days = null,
        ?string $referenceDate = null,
    ): float {
        if ($priceTableId) {
            $item = PriceTableItem::query()
                ->where('price_table_id', $priceTableId)
                ->whereHas('priceTable', fn ($table) => $table->validOn($referenceDate))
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

    /**
     * Preenche o preço dos itens que chegam sem `unit_price` com a mesma regra do formulário da tela
     * (`resolveUnitPrice` em resources/js/utils/priceTable.js): item da tabela de preço informada ou padrão,
     * preço por período na locação e, por fim, o preço de venda do produto. Tabela fora da vigência na data de
     * referência (hoje, quando não informada) é ignorada e cai para a padrão vigente. Itens com preço informado
     * (inclusive zero) ficam como estão.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function fillMissingUnitPrices(
        array $items,
        PriceTablePurpose $purpose,
        ?string $priceTableId = null,
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $referenceDate = null,
    ): array {
        $tables = [];
        $chosenIsValid = $priceTableId !== null && $priceTableId !== ''
            && PriceTable::query()->whereKey($priceTableId)->validOn($referenceDate)->exists();
        $tableFor = function (PriceTablePurpose $itemPurpose) use (&$tables, $purpose, $priceTableId, $chosenIsValid, $referenceDate): ?string {
            if ($itemPurpose === $purpose && $chosenIsValid) {
                return $priceTableId;
            }

            return $tables[$itemPurpose->value] ??= $this->defaultTableId($itemPurpose, $referenceDate);
        };
        $days = $startDate && $endDate && $endDate >= $startDate
            ? (int) Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1
            : null;

        return array_map(function (array $item) use ($purpose, $tableFor, $days, $referenceDate): array {
            $hasPrice = array_key_exists('unit_price', $item) && $item['unit_price'] !== null && $item['unit_price'] !== '';

            if ($hasPrice || isset($item['total']) || empty($item['product_id'])) {
                return $item;
            }

            $itemPurpose = ($item['commercial_intent'] ?? null) === 'sale' ? PriceTablePurpose::Sale : $purpose;
            $item['unit_price'] = $this->resolvePrice(
                (string) $item['product_id'],
                isset($item['product_variant_id']) ? (string) $item['product_variant_id'] : null,
                $tableFor($itemPurpose),
                $itemPurpose === PriceTablePurpose::Rental ? $days : null,
                $referenceDate,
            );

            return $item;
        }, $items);
    }

    public function defaultTableId(PriceTablePurpose $purpose, ?string $referenceDate = null): ?string
    {
        return PriceTableService::defaultForPurpose($purpose, $referenceDate)?->id;
    }
}
