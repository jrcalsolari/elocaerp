<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PartnerRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PartnerRole */
class PartnerRoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'role_key' => $this->role_key,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
        ];
    }
}
