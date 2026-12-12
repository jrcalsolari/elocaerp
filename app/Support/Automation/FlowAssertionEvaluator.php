<?php

declare(strict_types=1);

namespace App\Support\Automation;

final class FlowAssertionEvaluator
{
    /**
     * @param  list<array{path?: string, op?: string, value?: mixed}>  $assertions
     * @param  array<string, mixed>  $body
     */
    public static function passes(array $assertions, array $body): bool
    {
        if ($assertions === []) {
            return true;
        }

        foreach ($assertions as $assertion) {
            if (! is_array($assertion)) {
                continue;
            }
            $path = (string) ($assertion['path'] ?? '');
            $op = (string) ($assertion['op'] ?? 'eq');
            $expected = $assertion['value'] ?? null;

            $actual = $path === '' ? $body : data_get($body, $path);

            if (! self::compare($actual, $op, $expected)) {
                return false;
            }
        }

        return true;
    }

    private static function compare(mixed $actual, string $op, mixed $expected): bool
    {
        return match ($op) {
            'neq' => $actual != $expected,
            'gt' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            'gte' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            'lt' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            'lte' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
            'contains' => is_string($actual) && is_string($expected) && str_contains($actual, $expected),
            'empty' => blank($actual),
            'not_empty' => filled($actual),
            default => $actual == $expected,
        };
    }
}
