<?php

namespace App\Services\Stock;

use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class StockService
{
    public function __construct(
        private readonly StockLedger $ledger,
    ) {}

    public function balancesQuery(): Builder
    {
        return StockBalance::query()->forSaleQuantity()->with(['product', 'warehouse.branch']);
    }

    /**
     * Uma linha por transferência (perna de saída). Destino em destination_warehouse_id.
     */
    public function transfersQuery(): Builder
    {
        return StockMovement::query()
            ->transfers()
            ->with(['product', 'warehouse.branch', 'destinationWarehouse.branch', 'asset']);
    }

    /**
     * Totais por depósito para chips da posição de estoque.
     *
     * @return list<array{warehouse_id: string, positions: int, quantity: float, reserved: float, available: float}>
     */
    public function warehousePositionSummaries(): array
    {
        return StockBalance::query()
            ->forSaleQuantity()
            ->selectRaw('warehouse_id, COUNT(*) as positions, COALESCE(SUM(quantity), 0) as quantity, COALESCE(SUM(reserved_quantity), 0) as reserved')
            ->groupBy('warehouse_id')
            ->get()
            ->map(fn (StockBalance $row) => [
                'warehouse_id' => (string) $row->warehouse_id,
                'positions' => (int) $row->positions,
                'quantity' => (float) $row->quantity,
                'reserved' => (float) $row->reserved,
                'available' => (float) $row->quantity - (float) $row->reserved,
            ])
            ->values()
            ->all();
    }

    public function applyProductSearch(Builder $query, ?string $search): void
    {
        $term = trim((string) $search);

        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';

        $query->whereHas('product', function (Builder $product) use ($like) {
            $product->where(function (Builder $inner) use ($like) {
                $inner->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like);
            });
        });
    }

    public function getBalance(Product $product, Warehouse $warehouse)
    {
        return $this->ledger->getOrCreateBalance($product, $warehouse);
    }

    public function adjust(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        ?string $notes = null,
        ?string $userId = null,
        ?string $direction = null,
    ) {
        $signedQuantity = match ($direction) {
            'out' => -abs($quantity),
            'in' => abs($quantity),
            default => $quantity,
        };

        try {
            return $this->ledger->adjustSale($product, $warehouse, $signedQuantity, $notes, $userId);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'quantity' => $exception->getMessage(),
            ]);
        }
    }

    public function transfer(
        Product $product,
        Warehouse $from,
        Warehouse $to,
        float $quantity,
        ?string $notes = null,
        ?string $userId = null
    ): array {
        return $this->ledger->transferSaleQuantity($product, $from, $to, $quantity, $notes, $userId);
    }
}
