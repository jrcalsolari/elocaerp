<?php

namespace App\Support;

final class ProductNameLabel
{
    public static function format(?string $name, ?string $sku): string
    {
        $name = trim((string) $name);
        $sku = trim((string) $sku);

        if ($name !== '' && $sku !== '') {
            return "{$name} ({$sku})";
        }

        return $name !== '' ? $name : $sku;
    }
}
