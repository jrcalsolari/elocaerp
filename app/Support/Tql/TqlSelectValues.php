<?php

namespace App\Support\Tql;

final class TqlSelectValues
{
    /**
     * @param  list<array{id: string, name: string}>  $values
     */
    public static function label(array $values, ?string $id): string
    {
        $key = trim((string) $id);

        if ($key === '') {
            return '';
        }

        foreach ($values as $option) {
            if ((string) ($option['id'] ?? '') === $key) {
                return (string) ($option['name'] ?? $key);
            }
        }

        return $key;
    }
}
