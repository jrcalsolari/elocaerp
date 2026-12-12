<?php

declare(strict_types=1);

namespace App\Services\Activation\Identity;

use App\Services\Activation\Contracts\FiscalIdentityStrategy;
use RuntimeException;

/**
 * Estratégia nomeada para NFS-e municipal; parser fora do núcleo NF-e.
 */
final class MunicipalNfseIdentityStrategy implements FiscalIdentityStrategy
{
    public function strategyKey(): string
    {
        return 'nfse_municipal';
    }

    public function supportsModel(string $model): bool
    {
        return $model === 'nfse';
    }

    public function identityFromNormalized(array $normalized): string
    {
        $seed = (string) ($normalized['document']['access_key'] ?? '');

        if ($seed === '') {
            throw new RuntimeException('Identidade NFS-e ausente.');
        }

        return 'nfse:'.$seed;
    }
}
