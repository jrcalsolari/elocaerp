<?php

declare(strict_types=1);

namespace App\Services\Activation\Identity;

use App\Services\Activation\Contracts\FiscalIdentityStrategy;
use InvalidArgumentException;

final class CteAccessKeyIdentityStrategy implements FiscalIdentityStrategy
{
    public function strategyKey(): string
    {
        return 'cte_access_key';
    }

    public function supportsModel(string $model): bool
    {
        return $model === '57';
    }

    public function identityFromNormalized(array $normalized): string
    {
        $accessKey = (string) ($normalized['document']['access_key'] ?? '');

        if (strlen($accessKey) !== 44) {
            throw new InvalidArgumentException('Identidade CT-e inválida.');
        }

        return '57:'.$accessKey;
    }
}
