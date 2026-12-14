<?php

namespace App\Services\Commercial;

use App\Models\Product;
use Carbon\Carbon;

class AvailabilityCalendarService
{
    public function __construct(private readonly AvailabilityInventory $inventory) {}

    public function calendar(string $productId, string $month, ?string $warehouseId = null): array
    {
        $product = Product::query()->find($productId);

        if (! $product) {
            return [
                'month' => $month,
                'product' => null,
                'days' => [],
                'items' => [],
            ];
        }

        $start = Carbon::parse($month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $snapshot = $this->inventory->stockSnapshot($product, $warehouseId);
        $commitments = $this->inventory->commitmentsForProducts(
            [$product->id],
            $start->toDateString(),
            $end->toDateString(),
            $warehouseId,
        );

        $days = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $date = $cursor->toDateString();
            $dayCommitments = $commitments->filter(
                fn ($commitment) => $this->inventory->occupiesDate($commitment, $date)
            );
            $cell = $this->inventory->dayCell($snapshot, $dayCommitments, $date);

            $days[] = [
                ...$cell,
                'date' => $date,
                'commitments' => $dayCommitments->count(),
            ];

            $cursor->addDay();
        }

        return [
            'month' => $month,
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'control_mode' => $product->control_mode?->value ?? $product->control_mode,
                'tracks_stock' => $snapshot['tracks_stock'],
                'kind' => $snapshot['kind'],
                'stock' => $snapshot['tracks_stock'] ? $this->inventory->qty((float) $snapshot['stock']) : null,
            ],
            'days' => $days,
            'items' => $commitments->map(function ($item) {
                $endDate = $item->end_date?->toDateString();

                return [
                    'id' => $item->id,
                    'start_date' => $item->start_date?->toDateString(),
                    'end_date' => $endDate,
                    'quantity' => $this->inventory->qty((float) $item->quantity),
                    'status' => $item->status,
                    'layer' => $this->inventory->layer($item, $endDate ?? $item->start_date?->toDateString() ?? now()->toDateString()),
                    'commitment_type' => $item->commitment_type?->value ?? $item->commitment_type,
                    'overdue' => $this->inventory->isOverdue($item),
                ];
            })->values()->all(),
        ];
    }
}
