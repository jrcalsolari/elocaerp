<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GenericModelResource extends JsonResource
{
    /**
     * @var array<string, mixed>
     */
    protected array $extra = [];

    /**
     * @param  array<string, mixed>  $extra
     */
    public function withExtra(array $extra): static
    {
        $this->extra = $extra;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->toArray(),
            ...$this->extra,
        ];
    }
}
