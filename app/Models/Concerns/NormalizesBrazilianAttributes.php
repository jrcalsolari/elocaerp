<?php

namespace App\Models\Concerns;

use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Garante persistência com máscara em campos brasileiros (independente da origem: IA, API, formulário).
 */
trait NormalizesBrazilianAttributes
{
    protected function normalizedDocument(): Attribute
    {
        return Attribute::make(
            set: function (?string $value): ?string {
                if ($value === null || $value === '') {
                    return null;
                }

                $type = $this->attributes['type'] ?? null;

                if ($type instanceof \BackedEnum) {
                    $type = $type->value;
                }

                return BrazilianInputNormalizer::formatDocument($value, is_string($type) ? $type : null);
            },
        );
    }

    protected function normalizedPhone(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => BrazilianInputNormalizer::formatPhone($value),
        );
    }

    protected function normalizedCep(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => BrazilianInputNormalizer::formatCep($value),
        );
    }
}
