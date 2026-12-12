<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Api\ApiLabelPresenter;
use App\Support\Api\CastsApiDecimals;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FinancialTitleResource extends JsonResource
{
    use CastsApiDecimals;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $labels = app(ApiLabelPresenter::class)->forFinancialTitle($this->resource);

        return $this->castApiDecimals([
            ...$this->resource->toArray(),
            ...$labels,
            'partner_name' => $this->partner?->name,
            'chart_of_account_name' => $this->chartOfAccount?->name,
            'payment_method_name' => $this->paymentMethod?->name,
        ], [
            'amount',
            'gross_amount',
            'withholding_amount',
            'interest_amount',
            'discount_amount',
            'paid_amount',
        ]);
    }
}
