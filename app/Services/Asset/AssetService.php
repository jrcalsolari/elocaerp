<?php

namespace App\Services\Asset;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetMeter;
use App\Models\Branch;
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
