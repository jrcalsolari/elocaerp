<?php

namespace App\Reports\Support;

use App\Reports\ReportDefinition;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

final class ReportSort
{
    /** @var list<string> */
    public const NON_SORTABLE_KEYS = [
        'equipments',
        'products',
        'notes',
        'description',
        'subject',
        'item_description',
        'doc_notes',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array{key: string, direction: 'asc'|'desc'}|null
     */
    public static function resolve(ReportDefinition $definition, array $filters, array $columnCatalog): ?array
    {
        $key = trim((string) ($filters['sort'] ?? ''));
        if ($key === '') {
            return null;
        }

        $allowed = array_column($columnCatalog, 'key');
        if (! in_array($key, $allowed, true)) {
            return null;
        }

        if (in_array($key, self::NON_SORTABLE_KEYS, true)) {
            return null;
        }

        $direction = strtolower((string) ($filters['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

        return ['key' => $key, 'direction' => $direction];
    }

    /**
     * @param  array<int, array{key: string, label: string, sortable?: bool, default?: bool}>  $columns
     * @return array<int, array{key: string, label: string, sortable?: bool, default?: bool}>
     */
    public static function markSortableColumns(array $columns): array
    {
        return array_map(function (array $column) {
            $column['sortable'] = ! in_array($column['key'], self::NON_SORTABLE_KEYS, true);

            return $column;
        }, $columns);
    }

    /**
     * @param  array<string, string|callable(Builder, 'asc'|'desc'): void>  $map
     * @param  array<string, mixed>  $filters
     */
    public static function applyQueryOrder(
        Builder $query,
        ReportDefinition $definition,
        array $filters,
        array $map,
        ?string $defaultColumn = null,
        string $defaultDirection = 'desc',
    ): void {
        $key = trim((string) ($filters['sort'] ?? ''));
        $direction = strtolower((string) ($filters['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $query->reorder();

        if ($key !== '' && isset($map[$key]) && ! in_array($key, self::NON_SORTABLE_KEYS, true)) {
            $expr = $map[$key];
            if (is_callable($expr)) {
                $expr($query, $direction);

                return;
            }

            $query->orderBy($expr, $direction);

            return;
        }

        if ($defaultColumn !== null) {
            $query->orderBy($defaultColumn, $defaultDirection);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public static function sortRows(array $rows, string $key, string $direction): array
    {
        if ($rows === []) {
            return $rows;
        }

        usort($rows, function (array $left, array $right) use ($key, $direction) {
            $cmp = self::compareValues($left[$key] ?? null, $right[$key] ?? null);

            return $direction === 'desc' ? -$cmp : $cmp;
        });

        return $rows;
    }

    public static function usesMemorySort(ReportDefinition $definition): bool
    {
        if (in_array($definition->engine, ['ranking', 'abc'], true)) {
            return true;
        }

        if ($definition->engine === 'financial') {
            $preset = (string) $definition->option('preset', '');

            return in_array($preset, ['extrato', 'centro_custos', 'plano_contas', 'contas_bancarias'], true);
        }

        if ($definition->engine === 'stock' && (string) $definition->option('preset', 'saldo') === 'inventario') {
            return true;
        }

        return false;
    }

    private static function compareValues(mixed $left, mixed $right): int
    {
        if ($left === $right) {
            return 0;
        }

        if ($left === null || $left === '') {
            return 1;
        }

        if ($right === null || $right === '') {
            return -1;
        }

        $leftNum = self::parseNumber($left);
        $rightNum = self::parseNumber($right);
        if ($leftNum !== null && $rightNum !== null) {
            return $leftNum <=> $rightNum;
        }

        $leftTime = self::parseDateTime($left);
        $rightTime = self::parseDateTime($right);
        if ($leftTime !== null && $rightTime !== null) {
            return $leftTime <=> $rightTime;
        }

        return strnatcasecmp((string) $left, (string) $right);
    }

    private static function parseNumber(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $raw = trim((string) $value);
        if ($raw === '' || ! preg_match('/[\d,.-]/', $raw)) {
            return null;
        }

        if (str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        }

        return is_numeric($raw) ? (float) $raw : null;
    }

    private static function parseDateTime(mixed $value): ?int
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^\d{2}\/\d{2}\/\d{4}(?:\s+\d{2}:\d{2})?$/', $raw)) {
            $format = str_contains($raw, ':') ? 'd/m/Y H:i' : 'd/m/Y';

            try {
                return Carbon::createFromFormat($format, $raw)->getTimestamp();
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse($raw)->getTimestamp();
        } catch (\Throwable) {
            return null;
        }
    }
}
