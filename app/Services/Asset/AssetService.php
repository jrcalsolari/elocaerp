<?php

namespace App\Services\Asset;

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\StockMovementTrack;
use App\Models\Asset;
use App\Models\AssetMeter;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AssetService
{
    public function __construct(
        private readonly AssetStateMachine $stateMachine,
        private readonly StockLedger $stockLedger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Asset
    {
        return Asset::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Asset $asset, array $data): Asset
    {
        // QA2-COM-053 (RN-AUD-03): a situação só muda por transição (máquina de estados), nunca pelo Editar.
        unset($data['status']);

        if ($this->stockLedger->hasLedgerHistory($asset)) {
            unset($data['warehouse_id'], $data['branch_id']);
        }

        $asset->update($data);

        return $asset->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordMeter(Asset $asset, array $data): AssetMeter
    {
        return $asset->meters()->create([
            'meter_type' => $data['meter_type'],
            'value' => $data['value'],
            'read_at' => $data['read_at'] ?? now(),
        ]);
    }

    public function transition(Asset $asset, string $status): Asset
    {
        $target = AssetStatus::from($status);

        return DB::transaction(fn () => $this->stateMachine->transition($asset, $target));
    }

    /**
     * QA2-COM-053: o bem vendido pode voltar à frota pelo "Desfazer venda" quando nenhuma venda aprovada o mantém
     * vendido (venda por engano, código antigo sem `asset_id`). Null quando o bem não está vendido.
     *
     * @return array{allowed: bool, message: string|null}|null
     */
    public function mistakenSaleReversal(Asset $asset): ?array
    {
        if (AssetStatus::tryFrom((string) $asset->status) !== AssetStatus::Sold) {
            return null;
        }

        $sale = $this->saleHoldingAsset($asset);

        if ($sale !== null) {
            return ['allowed' => false, 'message' => $this->saleHoldingAssetMessage($sale)];
        }

        if ($this->outstandingSaleExits($asset) < 1) {
            return ['allowed' => false, 'message' => self::NO_SALE_EXIT_MESSAGE];
        }

        return ['allowed' => true, 'message' => null];
    }

    /**
     * QA2-COM-059: "Desfazer venda" estorna uma saída de venda que existiu; sem ela, a entrada deixaria a trilha +1.
     */
    public const NO_SALE_EXIT_MESSAGE = 'Não há saída de venda a estornar na trilha do bem: a situação "Vendido" não veio de uma venda com saída de estoque. Fale com o suporte para corrigir a situação.';

    /**
     * Saídas de venda ainda não estornadas na trilha de locação do bem: saídas e estornos referenciados a vendas
     * (aprovar, reabrir, cancelar) menos as entradas do "Desfazer venda" (referenciadas ao próprio bem).
     */
    public function outstandingSaleExits(Asset $asset): int
    {
        $bySales = (float) StockMovement::query()
            ->where('asset_id', $asset->id)
            ->where('track', StockMovementTrack::Rental)
            ->where('reference_type', (new CommercialDocument)->getMorphClass())
            ->whereIn('reference_id', CommercialDocument::query()
                ->withTrashed()
                ->whereIn('type', [CommercialDocumentType::Sale->value, CommercialDocumentType::SaleReturn->value])
                ->select('id'))
            ->sum('quantity');

        $mistakenSaleReversals = (float) StockMovement::query()
            ->where('asset_id', $asset->id)
            ->where('track', StockMovementTrack::Rental)
            ->where('reference_type', $asset->getMorphClass())
            ->where('reference_id', $asset->id)
            ->sum('quantity');

        return (int) round(-($bySales + $mistakenSaleReversals));
    }

    /**
     * QA2-COM-053 (RN-AUD-03/05, RN-PRD-07): Vendido → Disponível com motivo e entrada de estorno na trilha de
     * locação. Recusa quando o bem está numa venda aprovada: nesse caso o caminho é reabrir ou cancelar a venda.
     *
     * @throws InvalidArgumentException
     */
    public function reverseMistakenSale(Asset $asset, string $reason, ?string $userId = null): Asset
    {
        return DB::transaction(function () use ($asset, $reason, $userId): Asset {
            $asset = Asset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();

            if (AssetStatus::tryFrom((string) $asset->status) !== AssetStatus::Sold) {
                throw new InvalidArgumentException('Só um bem vendido pode voltar à frota por "Desfazer venda".');
            }

            if ($sale = $this->saleHoldingAsset($asset)) {
                throw new InvalidArgumentException($this->saleHoldingAssetMessage($sale));
            }

            if ($this->outstandingSaleExits($asset) < 1) {
                throw new InvalidArgumentException(self::NO_SALE_EXIT_MESSAGE);
            }

            $this->stockLedger->recordAssetEntry(
                $asset,
                $asset,
                "Venda desfeita: bem volta à frota. Motivo: {$reason}",
                $userId,
            );

            $this->stateMachine->revertSale($asset);
            $asset->update(['sold_at' => null]);

            activity()
                ->performedOn($asset)
                ->withProperties(['action' => 'sale_reversed', 'reason' => $reason])
                ->log("Venda do bem desfeita: {$reason}");

            return $asset->fresh();
        });
    }

    private function saleHoldingAsset(Asset $asset): ?CommercialDocument
    {
        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale->value)
            ->whereIn('status', [
                CommercialDocumentStatus::Approved->value,
                CommercialDocumentStatus::Active->value,
                CommercialDocumentStatus::Completed->value,
            ])
            ->whereHas('items', fn ($query) => $query->where('asset_id', $asset->id))
            ->first(['id', 'number', 'status']);
    }

    private function saleHoldingAssetMessage(CommercialDocument $sale): string
    {
        $number = $sale->number ?: 'sem número';

        return "O bem está na venda {$number}, aprovada: para devolvê-lo à frota, reabra ou cancele a venda.";
    }

    /**
     * @return array{out: StockMovement, in: StockMovement}
     */
    public function transfer(
        Asset $asset,
        Warehouse $toWarehouse,
        ?Branch $toBranch = null,
        ?string $notes = null,
        ?string $userId = null,
    ): array {
        return $this->stockLedger->transferAsset($asset, $toWarehouse, $toBranch, $notes, $userId);
    }

    public function assertLocationEditable(Asset $asset, array $data): void
    {
        if (! $this->stockLedger->hasLedgerHistory($asset)) {
            return;
        }

        foreach (['warehouse_id', 'branch_id'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $current = $asset->{$field};
            $incoming = $data[$field];

            if ((string) $current !== (string) $incoming) {
                throw new InvalidArgumentException(
                    'Depósito e filial só podem ser alterados enquanto o bem não teve movimentação. Use transferência.'
                );
            }
        }
    }
}
