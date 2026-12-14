<?php

namespace App\Services\Commercial;

use App\Models\Product;

class AvailabilityService
{
    public function __construct(private readonly AvailabilityInventory $inventory) {}

    /**
     * @param  string|null  $exceptDocumentId  ignora os compromissos deste documento (edição da própria locação)
     * @param  int  $maxDays  dias consultados a partir do início (a tela limita a 31; a validação da locação cobre o período inteiro)
     */
    public function check(
        string $productId,
        string $startDate,
        string $endDate,
        ?string $warehouseId = null,
        ?string $exceptDocumentId = null,
        int $maxDays = AvailabilityInventory::MAX_RANGE_DAYS,
    ): array {
        $product = Product::query()->find($productId);

        if (! $product) {
            return [
                'available' => false,
                'conflicts' => 0,
                'confirmed' => false,
                'projected' => false,
                'at_risk' => false,
                'stock' => null,
                'committed' => 0,
                'available_qty' => null,
                'tracks_stock' => false,
                'awaiting_inspection' => 0,
            ];
        }

        $dates = $this->inventory->dateRange($startDate, $endDate, $maxDays);
        $snapshot = $this->inventory->stockSnapshot($product, $warehouseId);
        $commitments = $this->inventory->commitmentsForProducts([$product->id], $dates[0], $dates[array_key_last($dates)], $warehouseId, $exceptDocumentId);

        $hasConfirmed = false;
        $hasProjected = false;
        $hasRisk = false;
        $conflictDays = 0;
        $minAvailable = null;
        $maxOccupied = 0.0;

        foreach ($dates as $date) {
            $dayCommitments = $commitments->filter(
                fn ($commitment) => $this->inventory->occupiesDate($commitment, $date)
            );
            $cell = $this->inventory->dayCell($snapshot, $dayCommitments, $date);
            $occupied = (float) $cell['confirmed'] + (float) $cell['projected'] + (float) $cell['at_risk'];
            $maxOccupied = max($maxOccupied, $occupied);

            if ((float) $cell['confirmed'] > 0) {
                $hasConfirmed = true;
            }

            if ((float) $cell['projected'] > 0) {
                $hasProjected = true;
            }

            if ((float) $cell['at_risk'] > 0) {
                $hasRisk = true;
            }

            if ($snapshot['tracks_stock']) {
                // Reservar exige o pior caso: confirmado + projetado + em risco.
                $worst = (float) $cell['available_worst'];
                $minAvailable = $minAvailable === null ? $worst : min($minAvailable, $worst);

                if ($worst <= 0) {
                    $conflictDays++;
                }
            } elseif ($occupied > 0) {
                $conflictDays++;
            }
        }

        $available = $snapshot['tracks_stock']
            ? ($minAvailable ?? 0) > 0
            : $conflictDays === 0;

        return [
            'available' => $available,
            'conflicts' => $conflictDays,
            'confirmed' => $hasConfirmed,
            'projected' => $hasProjected,
            'at_risk' => $hasRisk,
            'stock' => $snapshot['tracks_stock'] ? $this->inventory->qty((float) $snapshot['stock']) : null,
            'committed' => $this->inventory->qty($maxOccupied),
            'available_qty' => $snapshot['tracks_stock'] ? $this->inventory->qty((float) ($minAvailable ?? 0)) : null,
            'tracks_stock' => $snapshot['tracks_stock'],
            // RN-DSP-08 (QA2-COM-024): devolvido com vistoria aberta — fora do estoque até a liberação.
            'awaiting_inspection' => $this->inventory->qty((float) ($snapshot['awaiting_inspection'] ?? 0)),
        ];
    }
}
