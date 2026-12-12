<?php

namespace App\Construtor\Schema;

class SchemaNormalizer
{
    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public static function normalize(array $schema): array
    {
        if (isset($schema['layout']['components']) && is_array($schema['layout']['components'])) {
            $schema['layout']['components'] = array_map(
                fn (array $component) => self::normalizeComponent($component),
                $schema['layout']['components'],
            );
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $component
     * @return array<string, mixed>
     */
    private static function normalizeComponent(array $component): array
    {
        $type = $component['type'] ?? null;

        if ($type === 'heading') {
            if (! isset($component['text']) && isset($component['content'])) {
                $component['text'] = $component['content'];
                unset($component['content']);
            }

            $component['level'] ??= 1;
        }

        if ($type === 'metric' && isset($component['aggregation']) && is_array($component['aggregation'])) {
            $aggregationType = $component['aggregation']['type'] ?? 'count';

            if ($aggregationType === 'sum') {
                $component['aggregation']['field'] ??= 'total';
                $component['aggregation']['format'] ??= 'currency';
            }

            $component['aggregation'] ??= ['type' => 'count'];
        }

        if ($type === 'table') {
            $component['columns'] = array_values(array_filter(array_map(
                function ($column) {
                    if (! is_array($column)) {
                        return $column;
                    }

                    if (! isset($column['field']) && isset($column['accessor'])) {
                        $column['field'] = $column['accessor'];
                    }

                    if (! isset($column['field']) && isset($column['name'])) {
                        $column['field'] = $column['name'];
                    }

                    if (! isset($column['label']) && isset($column['header'])) {
                        $column['label'] = $column['header'];
                    }

                    unset($column['accessor'], $column['header'], $column['name']);

                    return $column;
                },
                $component['columns'] ?? [],
            ), function ($column) {
                if (! is_array($column)) {
                    return true;
                }

                return ($column['field'] ?? '') !== '';
            }));

            $component['sort'] = self::normalizeSort($component);
            unset($component['sorting']);
            $component['pagination'] ??= true;
        }

        if (isset($component['components']) && is_array($component['components'])) {
            $component['components'] = array_map(
                fn (array $child) => self::normalizeComponent($child),
                $component['components'],
            );
        }

        return $component;
    }

    /**
     * @param  array<string, mixed>  $component
     * @return array{field: string, direction: string}|null
     */
    private static function normalizeSort(array $component): ?array
    {
        $sort = $component['sort'] ?? null;

        if (is_array($sort) && isset($sort['field'])) {
            return [
                'field' => (string) $sort['field'],
                'direction' => strtolower((string) ($sort['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc',
            ];
        }

        $sorting = $component['sorting'] ?? null;

        if (! is_array($sorting)) {
            return null;
        }

        $field = $sorting['field'] ?? $sorting['by'] ?? null;

        if (! is_string($field) || $field === '') {
            return null;
        }

        $direction = strtolower((string) ($sorting['direction'] ?? $sorting['order'] ?? 'asc'));

        return [
            'field' => $field,
            'direction' => $direction === 'desc' ? 'desc' : 'asc',
        ];
    }
}
