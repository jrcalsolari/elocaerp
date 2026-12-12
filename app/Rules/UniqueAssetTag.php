<?php

namespace App\Rules;

use App\Models\Asset;
use App\Support\UniqueKeyNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueAssetTag implements ValidationRule
{
    public function __construct(
        private readonly ?string $ignoreAssetId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $tagKey = UniqueKeyNormalizer::normalizeAssetTag((string) $value);

        if ($tagKey === null) {
            return;
        }

        $query = Asset::query()->where('asset_tag_key', $tagKey);

        if ($this->ignoreAssetId !== null) {
            $query->where('id', '!=', $this->ignoreAssetId);
        }

        if ($query->exists()) {
            $fail('Já existe bem cadastrado com esta etiqueta patrimonial.');
        }
    }
}
