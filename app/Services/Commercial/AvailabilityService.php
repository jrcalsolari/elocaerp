<?php

namespace App\Services\Commercial;

use App\Models\Product;

class AvailabilityService
{
    public function __construct(private readonly AvailabilityInventory $inventory) {}

    public function check(string $productId, string $startDate, string $endDate, ?string $warehouseId = null): array
    {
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
            ];
        }

        $dates = $this->inventory->dateRange($startDate, $endDate);
        $snapshot = $this->inventory->stockSnapshot($product, $warehouseId);
        $commitments = $this->inventory->commitmentsForProducts([$product->id], $dates[0], $dates[array_key_last($dates)]);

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
                $minAvailable = $minAvailable === null
                    ? (float) $cell['available']
                    : min($minAvailable, (float) $cell['available']);

                if ((float) $cell['available'] <= 0) {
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
        ];
    }
}
