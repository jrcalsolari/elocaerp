<?php

namespace App\Support\Http;

use App\Models\Partner;
use Illuminate\Http\Request;

class CommercialCreateDefaults
{
    public static function partnerId(?Request $request): ?string
    {
        $partnerId = $request?->input('partner_id') ?: $request?->input('client_id');

        if (! filled($partnerId)) {
            return null;
        }

        $exists = Partner::query()
            ->whereKey($partnerId)
            ->where(function ($query) {
                $query->where('is_client', true)->orWhere('is_lead', true);
            })
            ->exists();

        return $exists ? (string) $partnerId : null;
    }
}
