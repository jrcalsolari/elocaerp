<?php

namespace App\Support\Export;

final class ExportColumnResolver
{
    /**
     * @param  array<int, array{key: string, label: string}>  $availableColumns
     * @param  list<string>  $requested
     * @return list<string>
     */
    public function resolve(array $availableColumns, array $requested, bool $allColumns = false): array
    {
        if ($allColumns || $this->requestsAllColumns($requested, $availableColumns)) {
            return collect($availableColumns)->pluck('key')->values()->all();
        }

        $availableKeys = collect($availableColumns)->pluck('key')->all();
        $resolved = [];

        foreach ($requested as $item) {
            $item = trim((string) $item);

            if ($item === '') {
                continue;
            }

            if (in_array($item, $availableKeys, true)) {
                $resolved[] = $item;

                continue;
            }

            $byKey = $this->matchKey($item, $availableKeys);

            if ($byKey !== null) {
                $resolved[] = $byKey;

                continue;
            }

            $byLabel = $this->matchLabel($item, $availableColumns);

            if ($byLabel !== null) {
                $resolved[] = $byLabel;
            }
        }

        return array_values(array_unique($resolved));
    }

    /**
     * @param  list<string>  $requested
     * @param  array<int, array{key: string, label: string}>  $availableColumns
     */
    private function requestsAllColumns(array $requested, array $availableColumns): bool
    {
        if ($requested === []) {
            return false;
        }

        $allPhrases = [
            'all',
            '*',
            'todas',
            'todos',
            'todas as colunas',
            'todas colunas',
            'all columns',
            'sim',
            'yes',
            'ok',
            'pode ser',
            'isso',
            'essas',
            'essas mesmas',
            'as mesmas',
            'as listadas',
            'as opções',
            'as opcoes',
        ];

        if (count($requested) === 1) {
            $single = $this->normalize($requested[0]);

            if (in_array($single, $allPhrases, true)) {
                return true;
            }

            if (str_contains($single, 'todas') && str_contains($single, 'colun')) {
                return true;
            }
        }

        $labels = collect($availableColumns)
            ->pluck('label')
            ->map(fn (string $label) => $this->normalize($label))
            ->all();

        if ($labels === []) {
            return false;
        }

        $normalized = array_map(fn (string $item) => $this->normalize($item), $requested);

        return count($normalized) === count($labels)
            && count(array_diff($normalized, $labels)) === 0;
    }

    /**
     * @param  list<string>  $availableKeys
     */
    private function matchKey(string $item, array $availableKeys): ?string
    {
        $needle = $this->normalize($item);

        foreach ($availableKeys as $key) {
            if ($this->normalize($key) === $needle) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{key: string, label: string}>  $availableColumns
     */
    private function matchLabel(string $item, array $availableColumns): ?string
    {
        $needle = $this->normalize($item);

        foreach ($availableColumns as $column) {
            if ($this->normalize($column['label']) === $needle) {
                return $column['key'];
            }
        }

        return null;
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));

        return str_replace(['_', '-'], ' ', $value);
    }
}
