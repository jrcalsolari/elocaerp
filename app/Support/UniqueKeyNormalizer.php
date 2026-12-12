<?php

namespace App\Support;

use App\Support\Brazilian\BrazilianInputNormalizer;

final class UniqueKeyNormalizer
{
    public static function normalizeSku(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtoupper(trim($value));

        return $normalized !== '' ? $normalized : null;
    }

    public static function normalizeLookupName(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim($value);

        return $normalized !== '' ? $normalized : null;
    }

    public static function normalizeGtin(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = BrazilianInputNormalizer::digitsOnly($value);

        return ($digits !== null && $digits !== '') ? $digits : null;
    }

    public static function normalizeAssetTag(?string $value): ?string
    {
        return self::normalizeSku($value);
    }
}
