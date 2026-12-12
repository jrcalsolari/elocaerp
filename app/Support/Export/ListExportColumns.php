<?php

namespace App\Support\Export;

final class ListExportColumns
{
    /**
     * @param  list<string>  $keys
     * @return array<int, array{key: string, label: string}>
     */
    public static function fromLabels(array $keys, array $labels): array
    {
        $columns = [];

        foreach ($keys as $key) {
            $columns[] = [
                'key' => $key,
                'label' => $labels[$key] ?? $key,
            ];
        }

        return $columns;
    }
}
