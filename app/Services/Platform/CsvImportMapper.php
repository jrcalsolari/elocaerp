<?php

namespace App\Services\Platform;

final class CsvImportMapper
{
    /**
     * @param  array<int, string|null>  $header
     * @param  array<int, string|null>  $row
     * @param  array<string, string|null>  $columnMap  target field => source column header
     * @return array<string, string>
     */
    public function mapRow(array $header, array $row, array $columnMap): array
    {
        $indexByHeader = [];
        foreach ($header as $index => $column) {
            $indexByHeader[trim((string) $column)] = $index;
        }

        $mapped = [];
        foreach ($columnMap as $targetKey => $sourceColumn) {
            $sourceColumn = trim((string) $sourceColumn);
            if ($sourceColumn === '') {
                continue;
            }

            $index = $indexByHeader[$sourceColumn] ?? null;
            if ($index === null) {
                continue;
            }

            $mapped[$targetKey] = trim((string) ($row[$index] ?? ''));
        }

        return $mapped;
    }

    public function detectDelimiter(string $firstLine): string
    {
        $semicolons = substr_count($firstLine, ';');
        $commas = substr_count($firstLine, ',');

        return $semicolons > $commas ? ';' : ',';
    }
}
