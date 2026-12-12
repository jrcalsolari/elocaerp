<?php

namespace App\Support\Api;

trait CastsApiDecimals
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    protected function castApiDecimals(array $data, array $fields): array
    {
        foreach ($fields as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                continue;
            }

            $data[$field] = (float) $data[$field];
        }

        return $data;
    }
}
