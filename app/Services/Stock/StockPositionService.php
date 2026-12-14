<?php

namespace App\Services\Stock;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Commercial\RentalAvailabilityGuard;
use App\Support\ProductStockRules;

class StockPositionService
{
    public function __construct(
        private readonly StockLedger $ledger,
    ) {}

    /**
     * @param  array<int, string>  $productIds
     * @return array<string, array<string, mixed>>
     */
    public function positionsForProducts(array $productIds, ?string $warehouseId, ?string $context = null): array
    {
        if ($warehouseId === null || $warehouseId === '' || $productIds === []) {
            return [];
        }

        $products = Product::query()
            ->whereIn('id', $productIds)
            ->get(['id', 'control_mode', 'tracks_stock', 'is_service', 'stock_min', 'rental_enabled', 'sale_enabled'])
            ->keyBy('id');

        $result = [];

        foreach ($productIds as $productId) {
            $product = $products->get($productId);

            if (! $product || ! ProductStockRules::tracksPhysicalStock($product)) {
                continue;
            }

            $position = $this->positionForProduct($product, $warehouseId, $context);

            if ($position !== null) {
                $result[$productId] = $position;
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function positionForProduct(Product $product, string $warehouseId, ?string $context = null): ?array
    {
        $hasSale = ProductStockRules::hasSaleQuantityStock($product);
        $hasRental = ProductStockRules::hasRentalFleet($product);

        if (! $hasSale && ! $hasRental) {
            return null;
        }

        if (ProductStockRules::isHybrid($product)) {
            return array_filter([
                'kind' => 'hybrid',
                'sale' => $hasSale ? $this->salePosition($product, $warehouseId) : null,
                'rental' => $hasRental ? $this->rentalPosition($product, $warehouseId) : null,
                'available' => $this->resolveContextAvailable($hasSale, $hasRental, $product, $warehouseId, $context),
                'below_min' => $this->isBelowMin($product, $hasSale, $hasRental, $warehouseId, $context),
                // QA2-COM-044: na venda, os bens disponíveis da frota no depósito, para escolher qual bem sai.
                'fleet_assets' => $context === 'sale' && $hasRental ? $this->availableFleetAssets($product, $warehouseId) : null,
            ], fn ($value) => $value !== null);
        }

        if ($hasRental && ! $hasSale) {
            $rental = $this->rentalPosition($product, $warehouseId);

            return [
                'kind' => 'serialized',
                'available' => $rental['available'],
                'below_min' => $product->stock_min !== null && $rental['available'] < (float) $product->stock_min,
            ];
        }

        $sale = $this->salePosition($product, $warehouseId);

        // QA2-COM-043 (RN-PRD-05): na venda, a coluna Estoque mostra o livre para venda (prateleira − compromissos de locação).
        if ($context === 'sale') {
            $warehouse = Warehouse::query()->find($warehouseId);
            $sale['available'] = $warehouse !== null
                ? app(SaleStockReservationService::class)->saleFreeQuantity($product, $warehouse)
                : $sale['available'];
        }

        return [
            'kind' => 'quantity',
            'available' => $sale['available'],
            'below_min' => $product->stock_min !== null && $sale['available'] < (float) $product->stock_min,
        ];
    }

    /**
     * @return array{available: float, kind: string}
     */
    protected function salePosition(Product $product, string $warehouseId): array
    {
        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouseId)
            ->first();

        $available = $balance
            ? (float) $balance->quantity - (float) $balance->reserved_quantity
            : 0.0;

        return ['available' => $available, 'kind' => 'quantity'];
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    protected function availableFleetAssets(Product $product, string $warehouseId): array
    {
        $guard = app(RentalAvailabilityGuard::class);

        return Asset::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouseId)
            ->where('status', AssetStatus::Available->value)
            ->orderBy('asset_tag')
            ->limit(100)
            ->get(['id', 'asset_tag', 'serial_number', 'warehouse_id'])
            ->map(function (Asset $asset) use ($guard, $product, $warehouseId) {
                // QA2-X-024: o seletor marca o bem que a venda recusaria por compromisso de locação (RN-PRD-07).
                $commitment = $guard->saleCommitmentViolation($product, $warehouseId, 1.0, (string) $asset->id);

                return [
                    'id' => (string) $asset->id,
                    'label' => collect([$asset->asset_tag, $asset->serial_number ? "série {$asset->serial_number}" : null])
                        ->filter()
                        ->implode(' · ') ?: (string) $asset->id,
                    'committed' => $commitment !== null,
                    'commitment_message' => $commitment,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{available: int, kind: string}
     */
    protected function rentalPosition(Product $product, string $warehouseId): array
    {
        $available = $this->ledger->rentalAvailableCount($product->id, $warehouseId);

        return ['available' => $available, 'kind' => 'serialized'];
    }

    protected function resolveContextAvailable(
        bool $hasSale,
        bool $hasRental,
        Product $product,
        string $warehouseId,
        ?string $context,
    ): float|int {
        if ($context === 'rental' && $hasRental) {
            return $this->rentalPosition($product, $warehouseId)['available'];
        }

        if ($context === 'sale' && $hasSale) {
            return $this->salePosition($product, $warehouseId)['available'];
        }

        if ($hasSale) {
            return $this->salePosition($product, $warehouseId)['available'];
        }

        return $this->rentalPosition($product, $warehouseId)['available'];
    }

    protected function isBelowMin(
        Product $product,
        bool $hasSale,
        bool $hasRental,
        string $warehouseId,
        ?string $context,
    ): bool {
        if ($product->stock_min === null) {
            return false;
        }

        $available = $this->resolveContextAvailable($hasSale, $hasRental, $product, $warehouseId, $context);

        return $available < (float) $product->stock_min;
    }
}
