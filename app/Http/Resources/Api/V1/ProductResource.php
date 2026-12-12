<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Api\ApiLabelPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $labels = app(ApiLabelPresenter::class)->forProduct($this->resource);

        return [
            ...$this->resource->toArray(),
            ...$labels,
            'category_name' => $this->category?->name,
        ];
    }
}
