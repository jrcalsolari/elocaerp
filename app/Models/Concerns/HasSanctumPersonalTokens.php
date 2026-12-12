<?php

namespace App\Models\Concerns;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Personal access tokens (Sanctum) sem colidir com Passport HasApiTokens.
 *
 * @see https://laravel.com/docs/13.x/sanctum#api-token-authentication
 */
trait HasSanctumPersonalTokens
{
    public mixed $sanctumAccessToken = null;

    public function withSanctumAccessToken(mixed $accessToken): static
    {
        $this->sanctumAccessToken = $accessToken;

        return $this;
    }

    /**
     * @return MorphMany<PersonalAccessToken, $this>
     */
    public function sanctumTokens(): MorphMany
    {
        return $this->morphMany(Sanctum::$personalAccessTokenModel, 'tokenable');
    }

    /**
     * @param  array<int, string>  $abilities
     */
    public function createSanctumToken(
        string $name,
        array $abilities = ['*'],
        ?DateTimeInterface $expiresAt = null,
    ): NewAccessToken {
        $plainTextToken = sprintf(
            '%s%s%s',
            config('sanctum.token_prefix', ''),
            $tokenEntropy = Str::random(40),
            hash('crc32b', $tokenEntropy),
        );

        $token = $this->sanctumTokens()->create([
            'name' => $name,
            'token' => hash('sha256', $plainTextToken),
            'abilities' => $abilities,
            'expires_at' => $expiresAt,
        ]);

        return new NewAccessToken($token, $token->getKey().'|'.$plainTextToken);
    }
}
