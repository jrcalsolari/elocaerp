<?php

namespace App\Reports\Support;

final class ReportDisplayMeta
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{totalRows: int, displayedRows: int, truncated: bool}
     */
    public static function fromResult(int $displayedRows, array $filters, array $existingMeta = [], array $totals = []): array
    {
        $perPage = (int) ($filters['per_page'] ?? 200);
        $totalRows = (int) ($existingMeta['totalRows'] ?? $totals['count'] ?? $displayedRows);

        if (isset($existingMeta['truncated'])) {
            return [
                'totalRows' => $totalRows,
                'displayedRows' => $displayedRows,
                'truncated' => (bool) $existingMeta['truncated'],
            ];
        }

        $truncated = $totalRows > $displayedRows
            || ($displayedRows >= $perPage && $displayedRows > 0);

        return [
            'totalRows' => max($totalRows, $displayedRows),
            'displayedRows' => $displayedRows,
            'truncated' => $truncated,
        ];
    }
}
