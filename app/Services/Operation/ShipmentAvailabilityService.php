<?php

namespace App\Services\Operation;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\OperationalCommitment;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use InvalidArgumentException;

class ShipmentAvailabilityService
{
    public function __construct(
        private readonly StockLedger $stockLedger,
    ) {}

    public function assertAssetAssignable(Asset $asset, ?CommercialDocument $exceptDocument = null): void
    {
        $this->assertAssetNotBlocked($asset);

        if ($this->hasActiveCommitmentOnOtherDocument($asset, $exceptDocument)) {
            throw new InvalidArgumentException(
                "O bem {$this->assetLabel($asset)} já está vinculado a outra locação ativa."
            );
        }
    }

    public function assertAssetShippable(Asset $asset, ?CommercialDocument $document = null): void
    {
        $status = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if (in_array($status, [AssetStatus::WithClient, AssetStatus::Sold, AssetStatus::Maintenance], true)) {
            throw new InvalidArgumentException(
                "O bem {$this->assetLabel($asset)} não pode ser enviado: situação \"{$status->label()}\"."
            );
        }

        if (in_array($status, [AssetStatus::Reserved, AssetStatus::Allocated], true)) {
            if ($document === null || ! $this->assetCommittedToDocument($asset, $document)) {
                throw new InvalidArgumentException(
                    "O bem {$this->assetLabel($asset)} não pode ser enviado: situação \"{$status->label()}\"."
                );
            }
        }
    }

    public function assertQuantityShippable(Product $product, Warehouse $warehouse, float $quantity): void
    {
        if (! ProductStockRules::preventsNegativeShipmentStock($product)) {
            return;
        }

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantidade deve ser maior que zero.');
        }

        $available = $this->availableQuantity($product, $warehouse);

        if ($available === null || $available < $quantity) {
            throw new InvalidArgumentException('Saldo insuficiente para envio.');
        }
    }

    public function availableQuantity(Product $product, Warehouse $warehouse): ?float
    {
        if (! ProductStockRules::preventsNegativeShipmentStock($product)) {
            return null;
        }

        $balance = $this->stockLedger->getOrCreateBalance($product, $warehouse);

        return (float) $balance->quantity;
    }

    protected function assertAssetNotBlocked(Asset $asset): void
    {
        $status = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if (in_array($status, [AssetStatus::WithClient, AssetStatus::Sold, AssetStatus::Maintenance], true)) {
            throw new InvalidArgumentException(
                "O bem {$this->assetLabel($asset)} não está disponível: situação \"{$status->label()}\"."
            );
        }

        if (in_array($status, [AssetStatus::Reserved, AssetStatus::Allocated], true)) {
            throw new InvalidArgumentException(
                "O bem {$this->assetLabel($asset)} não está disponível: situação \"{$status->label()}\"."
            );
        }
    }

    protected function hasActiveCommitmentOnOtherDocument(Asset $asset, ?CommercialDocument $exceptDocument): bool
    {
        $query = OperationalCommitment::query()
            ->where('asset_id', $asset->id)
            ->where('status', 'active')
            ->whereHas('document', function ($builder) {
                $builder->where('type', 'rental')
                    ->whereNotIn('status', ['cancelled', 'completed', 'reversed']);
            });

        if ($exceptDocument !== null) {
            $query->where('origin_document_id', '!=', $exceptDocument->id);
        }

        return $query->exists();
    }

    protected function assetCommittedToDocument(Asset $asset, CommercialDocument $document): bool
    {
        return OperationalCommitment::query()
            ->where('origin_document_id', $document->id)
            ->where('asset_id', $asset->id)
            ->where('status', 'active')
            ->exists();
    }

    protected function assetLabel(Asset $asset): string
    {
        return $asset->serial_number
            ?? $asset->asset_tag
            ?? (string) $asset->id;
    }
}
