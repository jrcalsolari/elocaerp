<?php

namespace App\Support\Fiscal;

/**
 * Arredondamento fiscal RN-FAT-34 / NT 007 — half-even (banker's rounding).
 */
final class FiscalRounding
{
    public static function roundHalfEven(float $value, int $decimals): float
    {
        return round($value, $decimals, PHP_ROUND_HALF_EVEN);
    }

    public static function money(float $value): float
    {
        return self::roundHalfEven($value, FiscalRates::MONEY_DECIMALS);
    }

    public static function aliq(float $value): float
    {
        return self::roundHalfEven($value, FiscalRates::ALIQ_DECIMALS);
    }
}
