<?php

namespace App\Rules;

use App\Models\Product;
use App\Support\UniqueKeyNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueProductGtin implements ValidationRule
{
    public function __construct(
        private readonly ?string $ignoreProductId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $gtinKey = UniqueKeyNormalizer::normalizeGtin((string) $value);

        if ($gtinKey === null) {
            return;
        }

        $query = Product::query()
            ->where('is_service', false)
            ->where('gtin_key', $gtinKey);

        if ($this->ignoreProductId !== null) {
            $query->where('id', '!=', $this->ignoreProductId);
        }

        if ($query->exists()) {
            $fail('Já existe produto cadastrado com este GTIN/EAN.');
        }
    }
}
