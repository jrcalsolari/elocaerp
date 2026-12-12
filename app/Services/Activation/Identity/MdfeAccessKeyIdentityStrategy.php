<?php

declare(strict_types=1);

namespace App\Services\Activation\Identity;

use App\Services\Activation\Contracts\FiscalIdentityStrategy;
use InvalidArgumentException;

final class MdfeAccessKeyIdentityStrategy implements FiscalIdentityStrategy
{
    public function strategyKey(): string
    {
        return 'mdfe_access_key';
    }

    public function supportsModel(string $model): bool
    {
        return $model === '58';
    }

    public function identityFromNormalized(array $normalized): string
    {
        $accessKey = (string) ($normalized['document']['access_key'] ?? '');

        if (strlen($accessKey) !== 44) {
            throw new InvalidArgumentException('Identidade MDF-e inválida.');
        }

        return '58:'.$accessKey;
    }
}
