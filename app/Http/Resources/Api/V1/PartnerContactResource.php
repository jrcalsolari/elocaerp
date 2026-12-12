<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PartnerContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PartnerContact */
class PartnerContactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'whatsapp_country_code' => $this->whatsapp_country_code,
            'is_primary' => $this->is_primary,
        ];
    }
}
