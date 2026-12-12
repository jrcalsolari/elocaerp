<?php

namespace App\Rules;

use App\Models\Branch;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueBranchDocument implements ValidationRule
{
    public function __construct(
        private readonly ?string $ignoreBranchId = null,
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

        $query = Branch::query()->where('document_digits', $digits);

        if ($this->ignoreBranchId !== null) {
            $query->where('id', '!=', $this->ignoreBranchId);
        }

        if ($query->exists()) {
            $fail('Já existe filial cadastrada com este CNPJ.');
        }
    }
}
