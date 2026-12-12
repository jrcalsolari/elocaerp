<?php

namespace App\Services\Auth;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

class SanctumTokenService
{
    /**
     * @param  array<int, string>|null  $abilities
     */
    public function issue(User $user, string $name, ?array $abilities = null, ?DateTimeInterface $expiresAt = null): NewAccessToken
    {
        return $user->createSanctumToken(
            $name,
            $abilities ?? ['api'],
            $expiresAt,
        );
    }

    /**
     * @return Collection<int, PersonalAccessToken>
     */
    public function listFor(User $user): Collection
    {
        return $user->sanctumTokens()
            ->orderByDesc('created_at')
            ->get();
    }

    public function revoke(User $user, int $tokenId): bool
    {
        $token = $user->sanctumTokens()->whereKey($tokenId)->first();

        if (! $token) {
            return false;
        }

        return (bool) $token->delete();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function serializeForProfile(Collection $tokens): array
    {
        return $tokens->map(fn (PersonalAccessToken $token) => [
            'id' => $token->id,
            'name' => $token->name,
            'abilities' => $token->abilities,
            'last_used_at' => $token->last_used_at instanceof Carbon
                ? $token->last_used_at->toIso8601String()
                : null,
            'created_at' => $token->created_at?->toIso8601String(),
            'expires_at' => $token->expires_at instanceof Carbon
                ? $token->expires_at->toIso8601String()
                : null,
        ])->all();
    }
}
