<?php

namespace App\Rules;

use App\Models\ProductVariant;
use App\Support\UniqueKeyNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueProductVariantSku implements ValidationRule
{
    public function __construct(
        private readonly ?string $ignoreVariantId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $skuKey = UniqueKeyNormalizer::normalizeSku((string) $value);

        if ($skuKey === null) {
            return;
        }

        $query = ProductVariant::query()->where('sku_key', $skuKey);

        if ($this->ignoreVariantId !== null) {
            $query->where('id', '!=', $this->ignoreVariantId);
        }

        if ($query->exists()) {
            $fail('Já existe variação cadastrada com este SKU.');
        }
    }
}
