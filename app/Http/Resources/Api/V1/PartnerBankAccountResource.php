<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PartnerBankAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PartnerBankAccount */
class PartnerBankAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bank_code' => $this->bank_code,
            'bank_name' => $this->bank_name,
            'agency' => $this->agency,
            'account_number' => $this->account_number,
            'account_type' => $this->account_type,
            'pix_key' => $this->pix_key,
            'is_primary' => $this->is_primary,
        ];
    }
}
