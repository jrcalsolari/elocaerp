<?php

namespace App\Services\Asset;

use App\Enums\AssetStatus;
use App\Models\Asset;
use InvalidArgumentException;

class AssetStateMachine
{
    public function transition(Asset $asset, AssetStatus $to): Asset
    {
        $from = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if ($from === $to) {
            return $asset;
        }

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new InvalidArgumentException(
                "Transição inválida: {$from->label()} → {$to->label()}"
            );
        }

        return $this->applyTransition($asset, $from, $to);
    }

    public function shipToClient(Asset $asset): Asset
    {
        $from = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if ($from === AssetStatus::WithClient) {
            return $asset;
        }

        if (! in_array($from, [AssetStatus::Available, AssetStatus::Reserved, AssetStatus::Allocated], true)) {
            throw new InvalidArgumentException(
                "O bem não pode ser enviado a partir da situação \"{$from->label()}\"."
            );
        }

        return $this->applyTransition($asset, $from, AssetStatus::WithClient);
    }

    public function returnFromClient(Asset $asset, bool $requiresInspection = false): Asset
    {
        $from = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if ($from === AssetStatus::WithClient) {
            $to = $requiresInspection ? AssetStatus::Maintenance : AssetStatus::Available;

            return $this->applyTransition($asset, $from, $to);
        }

        if ($from === AssetStatus::Maintenance && $requiresInspection) {
            return $asset;
        }

        throw new InvalidArgumentException(
            "O bem não está com o cliente (situação atual: {$from->label()})."
        );
    }

    protected function applyTransition(Asset $asset, AssetStatus $from, AssetStatus $to): Asset
    {
        $asset->update(['status' => $to->value]);

        activity()
            ->performedOn($asset)
            ->withProperties(['from' => $from->value, 'to' => $to->value])
            ->log('Situação do bem alterada');

        return $asset->fresh();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function availableTransitions(Asset $asset): array
    {
        $current = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        return collect($current->allowedTransitions())
            ->map(fn (AssetStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])
            ->values()
            ->all();
    }
}
