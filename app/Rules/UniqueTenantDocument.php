<?php

namespace App\Rules;

use App\Models\Tenant;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueTenantDocument implements ValidationRule
{
    public function __construct(
        private readonly ?string $ignoreTenantId = null,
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

        $query = Tenant::query()->where('document_digits', $digits);

        if ($this->ignoreTenantId !== null) {
            $query->where('id', '!=', $this->ignoreTenantId);
        }

        if ($query->exists()) {
            $fail('Já existe empresa cadastrada com este CPF/CNPJ.');
        }
    }
}
