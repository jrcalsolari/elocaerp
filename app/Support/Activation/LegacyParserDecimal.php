<?php

declare(strict_types=1);

namespace App\Support\Activation;

/**
 * Converte saída numérica legada do PurchaseXmlImportService sem propagar float no contrato.
 */
final class LegacyParserDecimal
{
    public static function money(mixed $value): string
    {
        return self::convert($value, 2);
    }

    public static function quantity(mixed $value): string
    {
        return self::convert($value, 4);
    }

    public static function rate(mixed $value): string
    {
        return self::convert($value, 4);
    }

    private static function convert(mixed $value, int $scale): string
    {
        if (is_float($value)) {
            return DecimalScale::of(number_format($value, $scale, '.', ''), $scale);
        }

        return DecimalScale::of($value, $scale);
    }
}
