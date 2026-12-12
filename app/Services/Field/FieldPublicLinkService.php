<?php

namespace App\Services\Field;

use App\Models\FieldPublicLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class FieldPublicLinkService
{
    public function create(Model $linkable, string $purpose, ?\DateTimeInterface $expiresAt = null): FieldPublicLink
    {
        return FieldPublicLink::query()->create([
            'token' => Str::random(48),
            'purpose' => $purpose,
            'linkable_type' => $linkable->getMorphClass(),
            'linkable_id' => $linkable->getKey(),
            'expires_at' => $expiresAt,
        ]);
    }

    public function resolve(string $token): ?FieldPublicLink
    {
        $link = FieldPublicLink::query()->where('token', $token)->first();
        if ($link === null) {
            return null;
        }
        if ($link->expires_at !== null && $link->expires_at->isPast()) {
            return null;
        }

        return $link;
    }
}
