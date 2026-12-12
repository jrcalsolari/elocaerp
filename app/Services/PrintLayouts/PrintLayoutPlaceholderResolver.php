<?php

namespace App\Services\PrintLayouts;

class PrintLayoutPlaceholderResolver
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function resolve(string $path, array $data): string
    {
        $segments = explode('.', $path);
        $value = $data;

        foreach ($segments as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return '';
            }
            $value = $value[$segment];
        }

        if (is_scalar($value) || $value === null) {
            return (string) ($value ?? '');
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function resolveString(string $template, array $data): string
    {
        return (string) preg_replace_callback('/\{\{([^}]+)\}\}/', function (array $matches) use ($data) {
            return $this->resolve(trim($matches[1]), $data);
        }, $template);
    }

    /**
     * @param  array<string, mixed>|null  $condition
     * @param  array<string, mixed>  $data
     */
    public function isVisible(?array $condition, array $data): bool
    {
        if ($condition === null) {
            return true;
        }

        $field = $condition['field'] ?? '';
        $op = $condition['op'] ?? 'filled';
        $expected = $condition['value'] ?? null;
        $actual = $this->resolve($field, $data);

        return match ($op) {
            'eq' => (string) $actual === (string) $expected,
            'neq' => (string) $actual !== (string) $expected,
            'filled' => filled($actual),
            'empty' => ! filled($actual),
            'gt' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            'lt' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            default => true,
        };
    }
}
