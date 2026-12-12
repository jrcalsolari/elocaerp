<?php

declare(strict_types=1);

namespace App\Services\Activation\Identity;

use App\Services\Activation\Contracts\FiscalIdentityStrategy;
use InvalidArgumentException;

final class NfeAccessKeyIdentityStrategy implements FiscalIdentityStrategy
{
    public function strategyKey(): string
    {
        return 'nfe_access_key';
    }

    public function supportsModel(string $model): bool
    {
        return $model === '55';
    }

    public function identityFromNormalized(array $normalized): string
    {
        $model = (string) ($normalized['document']['model'] ?? '');
        $accessKey = (string) ($normalized['document']['access_key'] ?? '');

        if ($model !== '55' || strlen($accessKey) !== 44) {
            throw new InvalidArgumentException('Identidade NF-e inválida.');
        }

        return $model.':'.$accessKey;
    }
}
