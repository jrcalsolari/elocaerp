<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\Partner;
use App\Support\Brazilian\BrazilianInputNormalizer;

final class ActivationFiscalPartnerResolver
{
    /**
     * @param  array<string, mixed>  $normalized
     */
    public function resolveCounterpartyDocument(array $normalized, string $branchRole): ?string
    {
        $counterparty = $branchRole === 'issuer'
            ? ($normalized['participants']['recipient'] ?? [])
            : ($normalized['participants']['issuer'] ?? []);

        return BrazilianInputNormalizer::digitsOnly($counterparty['document'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function resolvePartnerId(array $normalized, string $branchRole): ?string
    {
        $digits = $this->resolveCounterpartyDocument($normalized, $branchRole);

        if ($digits === null || $digits === '') {
            return null;
        }

        return Partner::query()->where('document_digits', $digits)->value('id');
    }
}
