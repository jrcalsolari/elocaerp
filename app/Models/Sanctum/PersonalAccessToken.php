<?php

namespace App\Models\Sanctum;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    /**
     * Tokens Sanctum ficam na conexão central (usuários centrais).
     */
    public function getConnectionName(): ?string
    {
        return config('sanctum.connection', 'central');
    }
}
