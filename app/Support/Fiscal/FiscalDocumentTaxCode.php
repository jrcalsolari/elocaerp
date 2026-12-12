<?php

declare(strict_types=1);

namespace App\Support\Fiscal;

/**
 * Códigos de imposto em fiscal_document_taxes — alinhados ao catálogo da NF-e/reforma.
 */
final class FiscalDocumentTaxCode
{
    public const MAX_LENGTH = 20;

    /**
     * Normaliza para persistência (uppercase, trim, comprimento até {@see MAX_LENGTH}).
     */
    public static function forStorage(mixed $code): string
    {
        $normalized = strtoupper(trim((string) ($code ?? '')));

        if ($normalized === '') {
            return 'UNKNOWN';
        }

        if (strlen($normalized) <= self::MAX_LENGTH) {
            return $normalized;
        }

        return match ($normalized) {
            'IBS_MUNICIPAL' => 'IBS_MUNICIPAL',
            default => substr($normalized, 0, self::MAX_LENGTH),
        };
    }
}
