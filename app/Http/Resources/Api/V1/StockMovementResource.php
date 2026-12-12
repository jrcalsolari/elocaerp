<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Api\ApiLabelPresenter;
use App\Support\Api\CastsApiDecimals;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockMovementResource extends JsonResource
{
    use CastsApiDecimals;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $labels = app(ApiLabelPresenter::class)->forStockMovement($this->resource);

        return $this->castApiDecimals([
            ...$this->resource->toArray(),
            ...$labels,
            'sku' => $this->product?->sku,
            'product_name' => $this->product?->name,
            'warehouse_name' => $this->warehouse?->name,
            'product' => $this->whenLoaded('product', fn () => [
                'id' => $this->product?->id,
                'name' => $this->product?->name,
                'sku' => $this->product?->sku,
            ]),
            'warehouse' => $this->whenLoaded('warehouse', fn () => [
                'id' => $this->warehouse?->id,
                'name' => $this->warehouse?->name,
            ]),
        ], [
            'quantity',
            'balance_after',
        ]);
    }
}
