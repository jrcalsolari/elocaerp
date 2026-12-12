<?php

declare(strict_types=1);

namespace App\Services\Activation\Contracts;

interface FiscalIdentityStrategy
{
    public function strategyKey(): string;

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function identityFromNormalized(array $normalized): string;

    public function supportsModel(string $model): bool;
}
