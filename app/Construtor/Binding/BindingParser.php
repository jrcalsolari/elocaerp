<?php

namespace App\Construtor\Binding;

class BindingParser
{
    private const ALLOWED_ROOTS = ['row', 'filters', 'form', 'params'];

    /**
     * @param  array<string, mixed>  $context
     */
    public static function resolve(mixed $value, array $context): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if (! preg_match('/^\{\{(.+?)\}\}$/', trim($value), $matches)) {
            return $value;
        }

        $path = trim($matches[1]);
        $segments = explode('.', $path);

        if ($segments === [] || ! in_array($segments[0], self::ALLOWED_ROOTS, true)) {
            throw new \InvalidArgumentException('Referência de dado não permitida.');
        }

        $current = $context;

        foreach ($segments as $segment) {
            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                return null;
            }

            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function resolveArray(array $input, array $context): array
    {
        $resolved = [];

        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $resolved[$key] = self::resolveArray($value, $context);

                continue;
            }

            $resolved[$key] = self::resolve($value, $context);
        }

        return $resolved;
    }
}
