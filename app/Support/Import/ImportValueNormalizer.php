<?php

declare(strict_types=1);

namespace App\Support\Import;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Converte o texto de uma célula para o tipo do campo, aceitando os formatos que aparecem em planilhas
 * brasileiras (1.234,56 / R$ / dd/mm/aaaa / sim-não). Cada conversão devolve o valor ou uma mensagem de erro.
 */
final class ImportValueNormalizer
{
    private const TRUE_VALUES = ['1', 'true', 'sim', 's', 'yes', 'y', 'x', 'ativo', 'ativa', 'verdadeiro', 'v', 'on'];

    private const FALSE_VALUES = ['0', 'false', 'nao', 'não', 'n', 'no', 'inativo', 'inativa', 'falso', 'f', 'off', '-'];

    /**
     * Forma comparável de um texto: minúsculo, sem acento, só letras e números.
     */
    public static function token(string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($value))) ?? '';
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array{value: mixed, error: ?string}
     */
    public static function cast(string $raw, array $field): array
    {
        $value = trim(str_replace("\u{00A0}", ' ', $raw));

        if ($value === '') {
            return ['value' => null, 'error' => null];
        }

        return match ($field['type']) {
            'boolean' => self::boolean($value),
            'integer' => self::integer($value),
            'number' => self::number($value),
            'date' => self::date($value, false),
            'datetime' => self::date($value, true),
            'enum' => self::enum($value, $field['options'] ?? []),
            'email' => filter_var(Str::lower($value), FILTER_VALIDATE_EMAIL) !== false
                ? ['value' => Str::lower($value), 'error' => null]
                : ['value' => null, 'error' => 'e-mail inválido'],
            default => self::text($value, $field['max'] ?? null),
        };
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    public static function boolean(string $value): array
    {
        $normalized = Str::lower(Str::ascii($value));

        return match (true) {
            in_array($normalized, self::TRUE_VALUES, true) => ['value' => true, 'error' => null],
            in_array($normalized, array_map(fn ($item) => Str::ascii($item), self::FALSE_VALUES), true) => ['value' => false, 'error' => null],
            default => ['value' => null, 'error' => 'use sim/não, 1/0 ou true/false'],
        };
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    public static function number(string $value): array
    {
        $number = self::parseNumber($value);

        return $number === null
            ? ['value' => null, 'error' => 'número inválido']
            : ['value' => $number, 'error' => null];
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    public static function integer(string $value): array
    {
        if (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $value)) {
            $value = str_replace('.', '', $value);
        }

        $number = self::parseNumber($value);

        if ($number === null || floor($number) !== $number) {
            return ['value' => null, 'error' => 'número inteiro inválido'];
        }

        return ['value' => (int) $number, 'error' => null];
    }

    /**
     * "1.234,56", "1,234.56", "R$ 99,90", "12%", "1234.5" → float.
     */
    public static function parseNumber(string $value): ?float
    {
        $clean = preg_replace('/[^\d,.\-]/', '', str_replace(['R$', '%', ' '], '', $value)) ?? '';

        if ($clean === '' || $clean === '-' || ! preg_match('/\d/', $clean)) {
            return null;
        }

        $lastComma = strrpos($clean, ',');
        $lastDot = strrpos($clean, '.');

        if ($lastComma !== false && $lastDot !== false) {
            $clean = $lastComma > $lastDot
                ? str_replace(',', '.', str_replace('.', '', $clean))
                : str_replace(',', '', $clean);
        } elseif ($lastComma !== false) {
            $clean = substr_count($clean, ',') > 1 ? str_replace(',', '', $clean) : str_replace(',', '.', $clean);
        } elseif ($lastDot !== false && substr_count($clean, '.') > 1) {
            $clean = str_replace('.', '', $clean);
        }

        return is_numeric($clean) ? (float) $clean : null;
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    public static function date(string $value, bool $withTime): array
    {
        $formats = $withTime
            ? ['Y-m-d H:i:s', 'Y-m-d H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i:s.uP', 'd/m/Y', 'Y-m-d', 'd-m-Y', 'd.m.Y']
            : ['Y-m-d', 'd/m/Y', 'd/m/y', 'd-m-Y', 'd.m.Y', 'Y/m/d', 'Y-m-d H:i:s', 'Y-m-d H:i', 'd/m/Y H:i', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s'];

        foreach ($formats as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value);
            } catch (Throwable) {
                continue;
            }

            if ($date !== false && $date->format($format) === $value || ($date !== false && self::sameMoment($date, $format))) {
                return ['value' => $withTime ? $date->format('Y-m-d H:i:s') : $date->format('Y-m-d'), 'error' => null];
            }
        }

        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            $serial = (float) $value;
            $date = CarbonImmutable::create(1899, 12, 30)->addDays((int) floor($serial))->addSeconds((int) round(($serial - floor($serial)) * 86400));

            return ['value' => $withTime ? $date->format('Y-m-d H:i:s') : $date->format('Y-m-d'), 'error' => null];
        }

        return ['value' => null, 'error' => 'data inválida (use dd/mm/aaaa ou aaaa-mm-dd)'];
    }

    /**
     * @param  list<array{value: string, label: string}>  $options
     * @return array{value: mixed, error: ?string}
     */
    public static function enum(string $value, array $options): array
    {
        $token = self::token($value);

        foreach ($options as $option) {
            if ($option['value'] === $value || self::token($option['value']) === $token || self::token($option['label']) === $token) {
                return ['value' => $option['value'], 'error' => null];
            }
        }

        $labels = array_slice(array_map(fn (array $option) => $option['label'], $options), 0, 8);

        return ['value' => null, 'error' => 'valor não aceito. Opções: '.implode(', ', $labels).(count($options) > 8 ? '…' : '')];
    }

    /**
     * @return array{value: mixed, error: ?string}
     */
    private static function text(string $value, ?int $max): array
    {
        if ($max !== null && mb_strlen($value) > $max) {
            return ['value' => null, 'error' => "texto maior que {$max} caracteres"];
        }

        return ['value' => $value, 'error' => null];
    }

    /**
     * Aceita datas sem zero à esquerda (1/2/2024) comparando o momento, não o texto.
     */
    private static function sameMoment(CarbonImmutable $date, string $format): bool
    {
        $errors = CarbonImmutable::getLastErrors();

        if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            return false;
        }

        return str_contains($format, '/') || str_contains($format, '-') || str_contains($format, '.')
            ? (int) $date->format('Y') >= 1900 && (int) $date->format('Y') <= 2200
            : false;
    }
}
