<?php

namespace App\Services\Operation;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\Inspection;
use App\Models\ReturnEntry;
use App\Services\Asset\AssetStateMachine;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class InspectionService
{
    public function __construct(
        private readonly AssetStateMachine $assetStateMachine,
        private readonly StockLedger $stockLedger,
    ) {}

    public function create(array $data): Inspection
    {
        if (empty($data['inspector_id']) && Auth::id()) {
            $data['inspector_id'] = Auth::id();
        }

        if (isset($data['return_id'])) {
            $data['predecessor_id'] = $data['return_id'];
            unset($data['return_id']);
        }

        if (isset($data['movement_id'])) {
            $data['predecessor_id'] = $data['movement_id'];
            unset($data['movement_id']);
        }

        if (isset($data['inspected_at'])) {
            $data['occurred_at'] = $data['inspected_at'];
            unset($data['inspected_at']);
        }

        if (! empty($data['asset_id'])) {
            $open = Inspection::query()
                ->where('asset_id', $data['asset_id'])
                ->where(fn ($query) => $query->whereNull('status')->orWhereNotIn('status', ['approved', 'rejected', 'cancelled']))
                ->when(! empty($data['predecessor_id']), fn ($query) => $query->where('predecessor_id', $data['predecessor_id']))
                ->exists();

            if ($open) {
                throw ValidationException::withMessages([
                    'asset_id' => 'Este bem já tem vistoria em aberto neste retorno: conclua a existente (aprovar ou reprovar) em vez de abrir outra.',
                ]);
            }
        }

        return Inspection::query()->create($data);
    }

    public function complete(Inspection $inspection, string $status, ?string $notes = null): Inspection
    {
        if (! in_array($status, ['approved', 'rejected'], true)) {
            throw new InvalidArgumentException('Situação de vistoria inválida.');
        }

        if (! in_array($inspection->status, ['pending', 'in_progress'], true)) {
            throw new InvalidArgumentException('Esta vistoria já foi concluída.');
        }

        return DB::transaction(function () use ($inspection, $status, $notes) {
            $inspection->update([
                'status' => $status,
                'notes' => $notes ?? $inspection->notes,
                // QA2-COM-029: grava a coluna real; `inspected_at` não é preenchível e era descartado em silêncio.
                'occurred_at' => now(),
                'inspector_id' => $inspection->inspector_id ?? Auth::id(),
            ]);

            if ($inspection->asset_id) {
                $this->applyAssetGate($inspection->fresh(), $status);
            }

            $this->syncReturnStatus($inspection);

            return $inspection->fresh(['asset', 'movement']);
        });
    }

    protected function applyAssetGate(Inspection $inspection, string $status): void
    {
        $asset = Asset::query()->find($inspection->asset_id);

        if ($asset === null) {
            return;
        }

        $current = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if ($status === 'approved') {
            if ($current === AssetStatus::Maintenance) {
                $this->assetStateMachine->transition($asset, AssetStatus::Available);

                $return = ReturnEntry::query()->find($inspection->return_id ?? $inspection->movement_id);

                if ($return !== null) {
                    $this->stockLedger->recordAssetEntry(
                        $asset->fresh(),
                        $return,
                        'Liberação após vistoria aprovada',
                        Auth::id(),
                    );
                }
            }

            return;
        }

        if ($status === 'rejected' && $current !== AssetStatus::Maintenance) {
            if ($current === AssetStatus::WithClient) {
                $this->assetStateMachine->returnFromClient($asset, true);
            } elseif ($current === AssetStatus::Available) {
                $this->assetStateMachine->transition($asset, AssetStatus::Maintenance);
            }
        }
    }

    protected function syncReturnStatus(Inspection $inspection): void
    {
        $returnId = $inspection->return_id ?? $inspection->movement_id;

        if ($returnId === null) {
            return;
        }

        $return = ReturnEntry::query()->find($returnId);

        if ($return === null || $return->status !== 'in_inspection') {
            return;
        }

        $pending = Inspection::query()
            ->where('predecessor_id', $returnId)
            ->whereIn('status', ['pending', 'in_progress'])
            ->exists();

        if (! $pending) {
            $return->update(['status' => 'received']);
        }
    }
}
