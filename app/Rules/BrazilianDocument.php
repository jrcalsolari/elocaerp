<?php

namespace App\Rules;

use App\Support\Brazilian\BrazilianDocumentValidator;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class BrazilianDocument implements ValidationRule
{
    public function __construct(
        private readonly ?string $personType = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $digits = BrazilianInputNormalizer::digitsOnly((string) $value);

        if ($digits === null || $digits === '') {
            $fail('Informe um CPF ou CNPJ válido.');

            return;
        }

        if (! BrazilianDocumentValidator::isValid($digits, $this->personType)) {
            $fail($this->personType === 'pf'
                ? 'CPF inválido.'
                : ($this->personType === 'pj' ? 'CNPJ inválido.' : 'CPF/CNPJ inválido.'));
        }
    }
}
