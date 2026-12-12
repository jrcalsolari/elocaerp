<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Api\ApiLabelPresenter;
use App\Support\Api\CommercialDocumentSaleNfePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommercialDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $labels = app(ApiLabelPresenter::class)->forCommercialDocument($this->resource);

        return [
            ...$this->resource->toArray(),
            ...$labels,
            'sale_nfe' => app(CommercialDocumentSaleNfePresenter::class)->forDocument($this->resource),
        ];
    }
}
