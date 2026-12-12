<?php

namespace App\Rules;

use App\Services\Partner\PartnerService;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniquePartnerDocument implements ValidationRule
{
    public function __construct(
        private readonly ?string $ignorePartnerId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $digits = BrazilianInputNormalizer::digitsOnly((string) $value);

        if ($digits === null || $digits === '') {
            return;
        }

        $existing = app(PartnerService::class)
            ->findExistingByDocument((string) $value, includeTrashed: false);

        if ($existing === null) {
            return;
        }

        if ($this->ignorePartnerId !== null && $existing->id === $this->ignorePartnerId) {
            return;
        }

        $fail('Já existe parceiro cadastrado com este CPF/CNPJ.');
    }
}
