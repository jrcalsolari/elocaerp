<?php

namespace App\Rules;

use App\Models\Partner;
use App\Support\UniqueKeyNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniquePartnerForeignDocument implements ValidationRule
{
    public function __construct(
        private readonly ?string $ignorePartnerId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $key = UniqueKeyNormalizer::normalizeLookupName((string) $value);

        if ($key === null) {
            return;
        }

        $normalizedKey = strtoupper($key);

        $query = Partner::query()
            ->whereNull('merged_into_id')
            ->where('foreign_document_key', $normalizedKey);

        if ($this->ignorePartnerId !== null) {
            $query->where('id', '!=', $this->ignorePartnerId);
        }

        if ($query->exists()) {
            $fail('Já existe parceiro cadastrado com este documento estrangeiro.');
        }
    }
}
