<?php

declare(strict_types=1);

namespace App\Services\Activation\Identity;

use App\Services\Activation\Contracts\FiscalIdentityStrategy;
use InvalidArgumentException;

final class NfceAccessKeyIdentityStrategy implements FiscalIdentityStrategy
{
    public function strategyKey(): string
    {
        return 'nfce_access_key';
    }

    public function supportsModel(string $model): bool
    {
        return $model === '65';
    }

    public function identityFromNormalized(array $normalized): string
    {
        $model = (string) ($normalized['document']['model'] ?? '');
        $accessKey = (string) ($normalized['document']['access_key'] ?? '');

        if ($model !== '65' || strlen($accessKey) !== 44) {
            throw new InvalidArgumentException('Identidade NFC-e inválida.');
        }

        return $model.':'.$accessKey;
    }
}
