<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Services\Activation\Contracts\FiscalIdentityStrategy;
use App\Services\Activation\Identity\CteAccessKeyIdentityStrategy;
use App\Services\Activation\Identity\MdfeAccessKeyIdentityStrategy;
use App\Services\Activation\Identity\MunicipalNfseIdentityStrategy;
use App\Services\Activation\Identity\NfceAccessKeyIdentityStrategy;
use App\Services\Activation\Identity\NfeAccessKeyIdentityStrategy;
use InvalidArgumentException;

final class FiscalIdentityRegistry
{
    /**
     * @var list<FiscalIdentityStrategy>
     */
    private array $strategies;

    public function __construct()
    {
        $this->strategies = [
            new NfeAccessKeyIdentityStrategy,
            new NfceAccessKeyIdentityStrategy,
            new MunicipalNfseIdentityStrategy,
            new CteAccessKeyIdentityStrategy,
            new MdfeAccessKeyIdentityStrategy,
        ];
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array{strategy: string, value: string, model: string}
     */
    public function resolve(array $normalized): array
    {
        $model = (string) ($normalized['document']['model'] ?? '');

        foreach ($this->strategies as $strategy) {
            if ($strategy->supportsModel($model)) {
                return [
                    'strategy' => $strategy->strategyKey(),
                    'value' => $strategy->identityFromNormalized($normalized),
                    'model' => $model,
                ];
            }
        }

        throw new InvalidArgumentException('Modelo fiscal não suportado pelo Implanter Agent nesta entrega.');
    }
}
