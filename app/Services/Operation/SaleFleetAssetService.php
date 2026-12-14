<?php

namespace App\Services\Operation;

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Asset\AssetStateMachine;
use App\Services\Commercial\RentalAvailabilityGuard;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use InvalidArgumentException;

/**
 * Venda de bem da frota (RN-PRD-07, QA2-COM-044).
 *
 * O item da venda guarda o `asset_id`. Em rascunho o bem só é validado (precisa estar disponível); a transição
 * para `sold` com a saída `exit` na trilha de locação acontece quando a venda é aprovada. Reabrir a venda ou
 * cancelá-la estorna: entrada na trilha de locação e o bem volta a `available` (RN-AUD-02/03).
 */
class SaleFleetAssetService
{
    public function __construct(
        private readonly StockLedger $stockLedger,
        private readonly AssetStateMachine $assetStateMachine,
        private readonly RentalAvailabilityGuard $availabilityGuard,
    ) {}

    /**
     * @throws InvalidArgumentException
     */
    public function assertSellable(Product $product, Asset $asset): void
    {
        if ($asset->product_id !== $product->id) {
            throw new InvalidArgumentException('O bem não pertence a este produto.');
        }

        if (! ProductStockRules::hasRentalFleet($product)) {
            throw new InvalidArgumentException('Este produto não possui frota de locação.');
        }

        $status = AssetStatus::tryFrom((string) $asset->status) ?? AssetStatus::Available;

        if ($status !== AssetStatus::Available) {
            throw new InvalidArgumentException('Somente bens disponíveis podem ser vendidos da frota.');
        }

        // QA2-COM-051: o bem disponível hoje pode estar prometido a uma locação futura do mesmo depósito.
        $violation = $this->availabilityGuard->saleCommitmentViolation(
            $product,
            filled($asset->warehouse_id) ? (string) $asset->warehouse_id : null,
            1.0,
            (string) $asset->id,
        );

        if ($violation !== null) {
            throw new InvalidArgumentException($violation);
        }
    }

    /**
     * Aprovação: os bens dos itens viram "Vendido" com a saída da frota. Idempotente (bem já vendido por esta venda fica).
     */
    public function sell(CommercialDocument $sale): void
    {
        foreach ($this->saleAssets($sale) as [$product, $asset]) {
            if ($this->soldBySale($sale, $asset)) {
                continue;
            }

            $this->assertSellable($product, $asset);

            $this->stockLedger->recordAssetExit(
                $asset,
                StockMovementType::Exit,
                $sale,
                'Venda do bem da frota',
                auth()->id(),
            );

            $this->assetStateMachine->markSold($asset);
            $asset->update(['sold_at' => now()]);
        }
    }

    /**
     * Reabertura ou cancelamento: o bem vendido por esta venda volta para a frota.
     */
    public function revert(CommercialDocument $sale): void
    {
        $number = $sale->number ?? $sale->id;

        foreach ($this->saleAssets($sale) as [, $asset]) {
            if (! $this->soldBySale($sale, $asset)) {
                continue;
            }

            $this->stockLedger->recordAssetEntry(
                $asset,
                $sale,
                "Estorno da venda {$number}: bem volta à frota",
                auth()->id(),
            );

            $this->assetStateMachine->revertSale($asset);
            $asset->update(['sold_at' => null]);
        }
    }

    /**
     * QA2-COM-066 (RN-PRD-05/07): a devolução de venda de bem da frota devolve o mesmo bem ao pool de locação:
     * entrada na trilha de locação com o `asset_id`, Vendido → Disponível e `sold_at` limpo. O pool de venda não muda.
     */
    public function returnToFleet(CommercialDocument $returnDocument, Asset $asset): void
    {
        $asset = Asset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();

        if (AssetStatus::tryFrom((string) $asset->status) !== AssetStatus::Sold) {
            throw new InvalidArgumentException(sprintf(
                'O bem %s não está vendido e não pode ser devolvido.',
                $asset->asset_tag ?: $asset->serial_number ?: $asset->id,
            ));
        }

        $number = $returnDocument->number ?? $returnDocument->id;

        $this->stockLedger->recordAssetEntry(
            $asset,
            $returnDocument,
            "Devolução de venda {$number}: bem volta à frota",
            auth()->id(),
        );

        $this->assetStateMachine->revertSale($asset);
        $asset->update(['sold_at' => null]);
    }

    /**
     * Bens que a devolução devolveu à frota e que ainda não foram estornados (entrada líquida na trilha de locação).
     *
     * @return list<Asset>
     */
    public function assetsReturnedBy(CommercialDocument $returnDocument): array
    {
        return StockMovement::query()
            ->where('reference_type', $returnDocument->getMorphClass())
            ->where('reference_id', $returnDocument->id)
            ->where('track', StockMovementTrack::Rental)
            ->whereNotNull('asset_id')
            ->selectRaw('asset_id, SUM(quantity) as net')
            ->groupBy('asset_id')
            ->get()
            ->filter(fn ($row) => (float) $row->net > 0.00001)
            ->map(fn ($row) => Asset::query()->find($row->asset_id))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Cancelar a devolução refaz a venda do bem: só se o bem ainda estiver disponível na frota.
     *
     * @return list<string>
     */
    public function returnReversalViolations(CommercialDocument $returnDocument): array
    {
        $violations = [];

        foreach ($this->assetsReturnedBy($returnDocument) as $asset) {
            $status = AssetStatus::tryFrom((string) $asset->status) ?? AssetStatus::Available;

            if ($status !== AssetStatus::Available) {
                $violations[] = sprintf(
                    'o bem %s devolvido à frota já está "%s"',
                    $asset->asset_tag ?: $asset->serial_number ?: $asset->id,
                    $status->label(),
                );
            }
        }

        return $violations;
    }

    /**
     * Cancelamento da devolução: o bem volta a Vendido, com a saída da trilha de locação referenciada à devolução.
     */
    public function reverseReturnToFleet(CommercialDocument $returnDocument, string $reason): void
    {
        $number = $returnDocument->number ?? $returnDocument->id;

        foreach ($this->assetsReturnedBy($returnDocument) as $asset) {
            $asset = Asset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();
            $status = AssetStatus::tryFrom((string) $asset->status) ?? AssetStatus::Available;

            if ($status !== AssetStatus::Available) {
                throw new InvalidArgumentException(sprintf(
                    'O bem %s devolvido à frota já está "%s": a devolução não pode ser cancelada.',
                    $asset->asset_tag ?: $asset->serial_number ?: $asset->id,
                    $status->label(),
                ));
            }

            $this->stockLedger->recordAssetExit(
                $asset,
                StockMovementType::Exit,
                $returnDocument,
                "Estorno da devolução {$number} (cancelamento): bem volta a vendido. {$reason}",
                auth()->id(),
            );

            $this->assetStateMachine->markSold($asset);
            $asset->update(['sold_at' => now()]);
        }
    }

    /**
     * @return list<array{0: Product, 1: Asset}>
     */
    private function saleAssets(CommercialDocument $sale): array
    {
        $sale->loadMissing(['items.product', 'items.asset']);

        return $sale->items
            ->filter(fn ($item) => filled($item->asset_id) && $item->product !== null && $item->asset !== null)
            ->map(fn ($item) => [$item->product, $item->asset])
            ->values()
            ->all();
    }

    /**
     * Saída líquida do bem por esta venda na trilha de locação (saída −1, estorno +1).
     */
    private function soldBySale(CommercialDocument $sale, Asset $asset): bool
    {
        // QA2-COM-066: a devolução da venda (e o estorno dela) também mexe no bem; conta na saída líquida da venda.
        $references = CommercialDocument::query()
            ->withTrashed()
            ->where('type', CommercialDocumentType::SaleReturn->value)
            ->where('parent_id', $sale->id)
            ->pluck('id')
            ->push($sale->id);

        $net = (float) StockMovement::query()
            ->where('asset_id', $asset->id)
            ->where('track', StockMovementTrack::Rental)
            ->where('reference_type', $sale->getMorphClass())
            ->whereIn('reference_id', $references)
            ->sum('quantity');

        return $net < -0.00001;
    }
}
