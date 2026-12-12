<?php

namespace App\Rules;

use App\Models\Product;
use App\Support\UniqueKeyNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueProductSku implements ValidationRule
{
    public function __construct(
        private readonly bool $isService,
        private readonly ?string $ignoreProductId = null,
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

        $query = Product::query()
            ->where('is_service', $this->isService)
            ->where('sku_key', $skuKey);

        if ($this->ignoreProductId !== null) {
            $query->where('id', '!=', $this->ignoreProductId);
        }

        if ($query->exists()) {
            $fail($this->isService
                ? 'Já existe serviço cadastrado com este SKU.'
                : 'Já existe produto cadastrado com este SKU.');
        }
    }
}
