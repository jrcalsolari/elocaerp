<?php

namespace App\Services\Stock;

use App\Enums\AssetStatus;
use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Support\ProductStockRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockLedger
{
    public function hasLedgerHistory(Asset $asset): bool
    {
        return StockMovement::query()
            ->where('asset_id', $asset->id)
            ->exists();
    }

    public function adjustSale(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        ?string $notes = null,
        ?string $userId = null,
        ?Model $reference = null,
    ): StockMovement {
        $this->assertSaleQuantityProduct($product);

        return DB::transaction(function () use ($product, $warehouse, $quantity, $notes, $userId, $reference) {
            $balance = $this->getOrCreateBalance($product, $warehouse);
            $newQuantity = (float) $balance->quantity + $quantity;

            if ($newQuantity < 0) {
                throw new InvalidArgumentException('Saldo insuficiente para este ajuste.');
            }

            if ($newQuantity < (float) $balance->reserved_quantity) {
                throw new InvalidArgumentException('A saída passa do disponível. Há quantidade reservada neste depósito.');
            }

            $balance->update(['quantity' => $newQuantity]);

            return $this->createMovement([
                'track' => StockMovementTrack::Sale,
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'type' => StockMovementType::Adjustment,
                'quantity' => $quantity,
                'balance_after' => $newQuantity,
                'notes' => $notes,
                'user_id' => $userId,
                'reference' => $reference,
            ]);
        });
    }

    /**
     * @return array{out: StockMovement, in: StockMovement}
     */
    public function transferSaleQuantity(
        Product $product,
        Warehouse $from,
        Warehouse $to,
        float $quantity,
        ?string $notes = null,
        ?string $userId = null,
    ): array {
        $this->assertSaleQuantityProduct($product);

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantidade deve ser maior que zero.');
        }

        return DB::transaction(function () use ($product, $from, $to, $quantity, $notes, $userId) {
            $fromBalance = $this->getOrCreateBalance($product, $from);

            if ((float) $fromBalance->quantity < $quantity) {
                throw new InvalidArgumentException('Saldo insuficiente na origem.');
            }

            if ((float) $fromBalance->quantity - $quantity < (float) $fromBalance->reserved_quantity) {
                throw new InvalidArgumentException('A quantidade passa do disponível. Há reserva neste depósito.');
            }

            $toBalance = $this->getOrCreateBalance($product, $to);
            $fromNew = (float) $fromBalance->quantity - $quantity;
            $toNew = (float) $toBalance->quantity + $quantity;

            $fromBalance->update(['quantity' => $fromNew]);
            $toBalance->update(['quantity' => $toNew]);

            $out = $this->createMovement([
                'track' => StockMovementTrack::Sale,
                'product_id' => $product->id,
                'warehouse_id' => $from->id,
                'destination_warehouse_id' => $to->id,
                'type' => StockMovementType::TransferOut,
                'quantity' => -$quantity,
                'balance_after' => $fromNew,
                'notes' => $notes,
                'user_id' => $userId,
            ]);

            $in = $this->createMovement([
                'track' => StockMovementTrack::Sale,
                'product_id' => $product->id,
                'warehouse_id' => $to->id,
                'destination_warehouse_id' => $from->id,
                'type' => StockMovementType::TransferIn,
                'quantity' => $quantity,
                'balance_after' => $toNew,
                'notes' => $notes,
                'user_id' => $userId,
            ]);

            return ['out' => $out, 'in' => $in];
        });
    }

    public function recordSaleEntry(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        ?Model $reference = null,
        ?string $notes = null,
        ?string $userId = null,
    ): StockMovement {
        $this->assertSaleQuantityProduct($product);

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantidade deve ser maior que zero.');
        }

        return DB::transaction(function () use ($product, $warehouse, $quantity, $reference, $notes, $userId) {
            $balance = $this->getOrCreateBalance($product, $warehouse);
            $newQuantity = (float) $balance->quantity + $quantity;

            $balance->update(['quantity' => $newQuantity]);

            return $this->createMovement([
                'track' => StockMovementTrack::Sale,
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'type' => StockMovementType::Entry,
                'quantity' => $quantity,
                'balance_after' => $newQuantity,
                'notes' => $notes,
                'user_id' => $userId,
                'reference' => $reference,
            ]);
        });
    }

    public function recordSaleExit(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        ?Model $reference = null,
        ?string $notes = null,
        ?string $userId = null,
    ): StockMovement {
        $this->assertSaleQuantityProduct($product);

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantidade deve ser maior que zero.');
        }

        return DB::transaction(function () use ($product, $warehouse, $quantity, $reference, $notes, $userId) {
            $balance = $this->getOrCreateBalance($product, $warehouse);
            $newQuantity = (float) $balance->quantity - $quantity;

            if ($newQuantity < 0) {
                throw new InvalidArgumentException('Saldo insuficiente para venda.');
            }

            $balance->update(['quantity' => $newQuantity]);

            return $this->createMovement([
                'track' => StockMovementTrack::Sale,
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'type' => StockMovementType::Exit,
                'quantity' => -$quantity,
                'balance_after' => $newQuantity,
                'notes' => $notes,
                'user_id' => $userId,
                'reference' => $reference,
            ]);
        });
    }

    public function recordShipmentEntry(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        ?Model $reference = null,
        ?string $notes = null,
        ?string $userId = null,
    ): StockMovement {
        if (! ProductStockRules::preventsNegativeShipmentStock($product)) {
            throw new InvalidArgumentException('Este produto não possui controle de estoque para retorno de locação.');
        }

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantidade deve ser maior que zero.');
        }

        return DB::transaction(function () use ($product, $warehouse, $quantity, $reference, $notes, $userId) {
            $balance = $this->getOrCreateBalance($product, $warehouse);
            $newQuantity = (float) $balance->quantity + $quantity;

            $balance->update(['quantity' => $newQuantity]);

            return $this->createMovement([
                'track' => StockMovementTrack::Rental,
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'type' => StockMovementType::Entry,
                'quantity' => $quantity,
                'balance_after' => $newQuantity,
                'notes' => $notes,
                'user_id' => $userId,
                'reference' => $reference,
            ]);
        });
    }

    public function recordShipmentExit(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        ?Model $reference = null,
        ?string $notes = null,
        ?string $userId = null,
    ): StockMovement {
        if (! ProductStockRules::preventsNegativeShipmentStock($product)) {
            throw new InvalidArgumentException('Este produto não possui controle de estoque para envio.');
        }

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantidade deve ser maior que zero.');
        }

        return DB::transaction(function () use ($product, $warehouse, $quantity, $reference, $notes, $userId) {
            $balance = $this->getOrCreateBalance($product, $warehouse);
            $newQuantity = (float) $balance->quantity - $quantity;

            if ($newQuantity < 0) {
                throw new InvalidArgumentException('Saldo insuficiente para envio.');
            }

            $balance->update(['quantity' => $newQuantity]);

            return $this->createMovement([
                'track' => StockMovementTrack::Rental,
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'type' => StockMovementType::Exit,
                'quantity' => -$quantity,
                'balance_after' => $newQuantity,
                'notes' => $notes,
                'user_id' => $userId,
                'reference' => $reference,
            ]);
        });
    }

    /**
     * @return array{out: StockMovement, in: StockMovement}
     */
    public function transferAsset(
        Asset $asset,
        Warehouse $toWarehouse,
        ?Branch $toBranch = null,
        ?string $notes = null,
        ?string $userId = null,
    ): array {
        $status = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if (! $status->isTransferable()) {
            throw new InvalidArgumentException('Somente bens disponíveis podem ser transferidos.');
        }

        $fromWarehouse = $asset->warehouse;
        $fromBranch = $asset->branch;

        if ($fromWarehouse === null) {
            throw new InvalidArgumentException('O bem precisa ter depósito de origem para transferência.');
        }

        if ($fromWarehouse->id === $toWarehouse->id && ($toBranch === null || $toBranch->id === $asset->branch_id)) {
            throw new InvalidArgumentException('Origem e destino devem ser diferentes.');
        }

        return DB::transaction(function () use ($asset, $fromWarehouse, $fromBranch, $toWarehouse, $toBranch, $notes, $userId) {
            $balanceAfterOrigin = $this->rentalOnHandCount($asset->product_id, $fromWarehouse->id, $asset->id);
            $balanceAfterDestination = $this->rentalOnHandCount($asset->product_id, $toWarehouse->id, $asset->id) + 1;

            $out = $this->createMovement([
                'track' => StockMovementTrack::Rental,
                'product_id' => $asset->product_id,
                'asset_id' => $asset->id,
                'warehouse_id' => $fromWarehouse->id,
                'branch_id' => $fromBranch?->id,
                'destination_warehouse_id' => $toWarehouse->id,
                'destination_branch_id' => $toBranch?->id ?? $toWarehouse->branch_id,
                'type' => StockMovementType::TransferOut,
                'quantity' => -1,
                'balance_after' => $balanceAfterOrigin,
                'notes' => $notes,
                'user_id' => $userId,
            ]);

            $asset->update([
                'warehouse_id' => $toWarehouse->id,
                'branch_id' => $toBranch?->id ?? $toWarehouse->branch_id,
            ]);

            $in = $this->createMovement([
                'track' => StockMovementTrack::Rental,
                'product_id' => $asset->product_id,
                'asset_id' => $asset->id,
                'warehouse_id' => $toWarehouse->id,
                'branch_id' => $toBranch?->id ?? $toWarehouse->branch_id,
                'destination_warehouse_id' => $fromWarehouse->id,
                'destination_branch_id' => $fromBranch?->id,
                'type' => StockMovementType::TransferIn,
                'quantity' => 1,
                'balance_after' => $balanceAfterDestination,
                'notes' => $notes,
                'user_id' => $userId,
            ]);

            return ['out' => $out, 'in' => $in];
        });
    }

    public function recordAssetExit(
        Asset $asset,
        StockMovementType $type,
        ?Model $reference = null,
        ?string $notes = null,
        ?string $userId = null,
    ): StockMovement {
        if (! in_array($type, [StockMovementType::Exit, StockMovementType::TransferOut], true)) {
            throw new InvalidArgumentException('Tipo de saída inválido para bem.');
        }

        $warehouse = $asset->warehouse;

        if ($warehouse === null) {
            throw new InvalidArgumentException('O bem precisa ter depósito para registrar saída.');
        }

        return DB::transaction(function () use ($asset, $type, $warehouse, $reference, $notes, $userId) {
            $balanceAfter = $this->rentalOnHandCount($asset->product_id, $warehouse->id, $asset->id);

            return $this->createMovement([
                'track' => StockMovementTrack::Rental,
                'product_id' => $asset->product_id,
                'asset_id' => $asset->id,
                'warehouse_id' => $warehouse->id,
                'branch_id' => $asset->branch_id,
                'type' => $type,
                'quantity' => -1,
                'balance_after' => $balanceAfter,
                'notes' => $notes,
                'user_id' => $userId,
                'reference' => $reference,
            ]);
        });
    }

    public function recordAssetEntry(
        Asset $asset,
        ?Model $reference = null,
        ?string $notes = null,
        ?string $userId = null,
    ): StockMovement {
        $warehouse = $asset->warehouse;

        if ($warehouse === null) {
            throw new InvalidArgumentException('O bem precisa ter depósito para registrar entrada.');
        }

        return $this->createMovement([
            'track' => StockMovementTrack::Rental,
            'product_id' => $asset->product_id,
            'asset_id' => $asset->id,
            'warehouse_id' => $warehouse->id,
            'branch_id' => $asset->branch_id,
            'type' => StockMovementType::Entry,
            'quantity' => 1,
            'balance_after' => $this->rentalOnHandCount($asset->product_id, $warehouse->id, $asset->id) + 1,
            'notes' => $notes,
            'user_id' => $userId,
            'reference' => $reference,
        ]);
    }

    /**
     * Bens do produto fisicamente no depósito (saldo corrido da trilha de locação). Bem com cliente, em manutenção
     * ou vendido não está na prateleira; o próprio bem movimentado fica fora da conta, para o saldo não depender
     * de a situação dele ter mudado antes ou depois do movimento.
     */
    public function rentalOnHandCount(string $productId, string $warehouseId, ?string $exceptAssetId = null): int
    {
        return Asset::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->whereIn('status', [
                AssetStatus::Available->value,
                AssetStatus::Reserved->value,
                AssetStatus::Allocated->value,
            ])
            ->when($exceptAssetId, fn ($query) => $query->whereKeyNot($exceptAssetId))
            ->count();
    }

    public function rentalAvailableCount(string $productId, ?string $warehouseId = null): int
    {
        $query = Asset::query()
            ->where('product_id', $productId)
            ->where('status', AssetStatus::Available->value);

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        return $query->count();
    }

    public function getOrCreateBalance(Product $product, Warehouse $warehouse): StockBalance
    {
        return StockBalance::query()->firstOrCreate(
            [
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
            ],
            ['quantity' => 0, 'reserved_quantity' => 0],
        );
    }

    protected function assertSaleQuantityProduct(Product $product): void
    {
        if (! ProductStockRules::hasSaleQuantityStock($product)) {
            throw new InvalidArgumentException('Este produto não possui estoque quantitativo de venda.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function createMovement(array $data): StockMovement
    {
        $reference = $data['reference'] ?? null;
        unset($data['reference']);

        if ($reference instanceof Model) {
            $data['reference_type'] = $reference->getMorphClass();
            $data['reference_id'] = $reference->getKey();
        }

        if ($data['track'] instanceof StockMovementTrack) {
            $data['track'] = $data['track']->value;
        }

        return StockMovement::query()->create($data);
    }
}
