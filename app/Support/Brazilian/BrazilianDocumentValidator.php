<?php

namespace App\Support\Brazilian;

final class BrazilianDocumentValidator
{
    public static function isValid(?string $digits, ?string $personType = null): bool
    {
        $digits = BrazilianInputNormalizer::digitsOnly($digits);

        if ($digits === null || $digits === '') {
            return false;
        }

        return match ($personType) {
            'pf' => self::isValidCpf($digits),
            'pj' => self::isValidCnpj($digits),
            default => strlen($digits) === 11
                ? self::isValidCpf($digits)
                : (strlen($digits) === 14 && self::isValidCnpj($digits)),
        };
    }

    public static function isValidCpf(string $digits): bool
    {
        if (strlen($digits) !== 11 || preg_match('/^(\d)\1{10}$/', $digits)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;

            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $digits[$i] * (($t + 1) - $i);
            }

            $digit = ((10 * $sum) % 11) % 10;

            if ((int) $digits[$t] !== $digit) {
                return false;
            }
        }

        return true;
    }

    public static function isValidCnpj(string $digits): bool
    {
        if (strlen($digits) !== 14 || preg_match('/^(\d)\1{13}$/', $digits)) {
            return false;
        }

        $weightsFirst = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $weightsSecond = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        $sum = 0;

        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $digits[$i] * $weightsFirst[$i];
        }

        $remainder = $sum % 11;
        $firstDigit = $remainder < 2 ? 0 : 11 - $remainder;

        if ((int) $digits[12] !== $firstDigit) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 13; $i++) {
            $sum += (int) $digits[$i] * $weightsSecond[$i];
        }

        $remainder = $sum % 11;
        $secondDigit = $remainder < 2 ? 0 : 11 - $remainder;

        return (int) $digits[13] === $secondDigit;
    }
}
