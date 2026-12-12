<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Api\CastsApiDecimals;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockBalanceResource extends JsonResource
{
    use CastsApiDecimals;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->castApiDecimals([
            ...$this->resource->toArray(),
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
            'reserved_quantity',
            'available',
        ]);
    }
}
