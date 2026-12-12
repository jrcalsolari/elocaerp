<?php

declare(strict_types=1);

namespace App\Support\Activation;

use App\Support\UniqueKeyNormalizer;

/**
 * Identidade do item como veio no XML. GTIN genérico (SEM GTIN, só zeros) não agrupa produtos diferentes.
 */
final class ActivationXmlProductIdentity
{
    /**
     * @param  array<string, mixed>  $item
     */
    public static function key(array $item): string
    {
        $gtin = self::usableGtin($item['barcode'] ?? null);

        if ($gtin !== null) {
            return 'gtin:'.$gtin;
        }

        $sku = trim((string) ($item['supplier_code'] ?? ''));

        if ($sku !== '' && ! self::isPlaceholder($sku)) {
            return 'sku:'.mb_strtoupper($sku);
        }

        $description = mb_strtoupper(mb_substr(trim((string) ($item['description'] ?? '')), 0, 80));
        $ncm = preg_replace('/\D/', '', (string) ($item['ncm'] ?? '')) ?? '';

        if ($description !== '') {
            return 'desc:'.$description.'|'.$ncm;
        }

        return 'line:'.(string) ($item['item_number'] ?? '0');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function label(array $item): string
    {
        $description = trim((string) ($item['description'] ?? ''));

        if ($description !== '') {
            return mb_substr($description, 0, 120);
        }

        $sku = trim((string) ($item['supplier_code'] ?? ''));

        return $sku !== '' ? $sku : self::key($item);
    }

    public static function usableGtin(mixed $barcode): ?string
    {
        if (is_string($barcode) && self::isPlaceholder($barcode)) {
            return null;
        }

        $gtin = UniqueKeyNormalizer::normalizeGtin(is_string($barcode) ? $barcode : null);

        if ($gtin === null || strlen($gtin) < 8 || preg_match('/^0+$/', $gtin) === 1) {
            return null;
        }

        return $gtin;
    }

    private static function isPlaceholder(string $value): bool
    {
        $normalized = mb_strtoupper(trim($value));

        return in_array($normalized, ['SEM GTIN', 'SEMGTIN', 'SEM EAN', 'SEM CODIGO', 'SEM CÓDIGO'], true);
    }
}
