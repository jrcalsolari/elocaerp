<?php

namespace App\Services\Asset;

use App\Enums\AssetStatus;
use App\Models\Asset;
use InvalidArgumentException;

class AssetStateMachine
{
    /**
     * Situações que não mudam pelo seletor do bem: "Vendido" só pela venda aprovada (QA2-COM-059, RN-PRD-07), que
     * grava a saída de estoque, o `sold_at` e confere os compromissos de locação ({@see markSold()}).
     *
     * @var list<AssetStatus>
     */
    public const SYSTEM_ONLY_TARGETS = [AssetStatus::Sold];

    public function transition(Asset $asset, AssetStatus $to): Asset
    {
        $from = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if ($from === $to) {
            return $asset;
        }

        if (in_array($to, self::SYSTEM_ONLY_TARGETS, true)) {
            throw new InvalidArgumentException(
                'O bem só fica "Vendido" por uma venda aprovada: registre a venda do bem (com a saída de estoque e a conferência das locações).'
            );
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

    /**
     * Venda aprovada do bem da frota (SaleFleetAssetService): Disponível → Vendido, depois da saída de estoque.
     */
    public function markSold(Asset $asset): Asset
    {
        $from = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if ($from === AssetStatus::Sold) {
            return $asset;
        }

        if (! in_array(AssetStatus::Sold, $from->allowedTransitions(), true)) {
            throw new InvalidArgumentException(
                "Transição inválida: {$from->label()} → ".AssetStatus::Sold->label()
            );
        }

        return $this->applyTransition($asset, $from, AssetStatus::Sold);
    }

    /**
     * Estorno da venda do bem da frota (reabertura ou cancelamento da venda, QA2-COM-044): Vendido → Disponível.
     * Fora da máquina normal, onde Vendido é terminal; só o estorno da venda usa esta saída.
     */
    public function revertSale(Asset $asset): Asset
    {
        $from = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if ($from !== AssetStatus::Sold) {
            return $asset;
        }

        return $this->applyTransition($asset, $from, AssetStatus::Available);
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
            ->reject(fn (AssetStatus $status) => in_array($status, self::SYSTEM_ONLY_TARGETS, true))
            ->map(fn (AssetStatus $status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])
            ->values()
            ->all();
    }
}
