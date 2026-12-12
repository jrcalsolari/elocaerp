<?php

declare(strict_types=1);

namespace App\Support\Activation;

use InvalidArgumentException;

final class DecimalScale
{
    public static function money(mixed $value): string
    {
        return self::of($value, 2);
    }

    public static function quantity(mixed $value): string
    {
        return self::of($value, 4);
    }

    public static function rate(mixed $value): string
    {
        return self::of($value, 4);
    }

    public static function of(mixed $value, int $scale): string
    {
        if (is_float($value)) {
            throw new InvalidArgumentException('Valor decimal não pode passar por float.');
        }

        if (is_int($value)) {
            $raw = (string) $value;
        } elseif (is_string($value)) {
            $raw = trim(str_replace(',', '.', $value));

            if ($raw === '') {
                $raw = '0';
            }
        } else {
            throw new InvalidArgumentException('Valor decimal inválido.');
        }

        if (! preg_match('/^-?\d+(\.\d+)?$/', $raw)) {
            throw new InvalidArgumentException('Valor decimal inválido.');
        }

        return bcadd($raw, '0', $scale);
    }

    public static function same(mixed $left, mixed $right, int $scale): bool
    {
        return bccomp(self::of($left, $scale), self::of($right, $scale), $scale) === 0;
    }

    /**
     * Tolerância monetária comum em NF-e por arredondamento linha a linha vs vProd.
     */
    public static function sameMoneyWithinTolerance(mixed $left, mixed $right, string $maxDelta = '0.02'): bool
    {
        if (self::same($left, $right, 2)) {
            return true;
        }

        $delta = bcsub(self::of($left, 2), self::of($right, 2), 2);

        if (bccomp($delta, '0', 2) < 0) {
            $delta = bcmul($delta, '-1', 2);
        }

        return bccomp($delta, self::money($maxDelta), 2) <= 0;
    }

    public static function sum(array $values, int $scale): string
    {
        $total = self::of('0', $scale);

        foreach ($values as $value) {
            $total = bcadd($total, self::of($value, $scale), $scale);
        }

        return $total;
    }
}
