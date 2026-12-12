<?php

namespace App\Support\Field;

final class FieldActivityColor
{
    public const DEFAULT = '#3B82F6';

    /**
     * Tokens antigos (StatusBadge) → hex, para registros já gravados.
     *
     * @var array<string, string>
     */
    public const TOKENS = [
        'gray' => '#6B7280',
        'grey' => '#6B7280',
        'red' => '#EF4444',
        'orange' => '#F97316',
        'amber' => '#F59E0B',
        'yellow' => '#EAB308',
        'green' => '#22C55E',
        'emerald' => '#10B981',
        'teal' => '#14B8A6',
        'cyan' => '#06B6D4',
        'blue' => '#3B82F6',
        'indigo' => '#6366F1',
        'violet' => '#8B5CF6',
        'purple' => '#A855F7',
        'pink' => '#EC4899',
        'slate' => '#0F172A',
    ];

    public static function isValid(?string $value): bool
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return false;
        }

        if (self::parseHex($raw) !== null) {
            return true;
        }

        return isset(self::TOKENS[strtolower($raw)]);
    }

    public static function hex(?string $value, string $fallback = self::DEFAULT): string
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return strtoupper($fallback);
        }

        $hex = self::parseHex($raw);
        if ($hex !== null) {
            return $hex;
        }

        return self::TOKENS[strtolower($raw)] ?? strtoupper($fallback);
    }

    public static function parseHex(string $value): ?string
    {
        $raw = trim($value);

        if (preg_match('/^#([0-9A-Fa-f]{6})$/', $raw, $matches) === 1) {
            return '#'.strtoupper($matches[1]);
        }

        if (preg_match('/^#([0-9A-Fa-f]{3})$/', $raw, $matches) === 1) {
            $short = strtoupper($matches[1]);

            return '#'.$short[0].$short[0].$short[1].$short[1].$short[2].$short[2];
        }

        return null;
    }
}
