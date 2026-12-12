<?php

namespace App\Construtor\Schema;

class PatchApplier
{
    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    public static function apply(array $schema, array $patch): array
    {
        $operations = $patch['operations'] ?? [];

        foreach ($operations as $operation) {
            $schema = self::applyOperation($schema, $operation);
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function applyOperation(array $schema, array $operation): array
    {
        $action = $operation['action'] ?? null;

        return match ($action) {
            'add' => self::addComponent($schema, $operation),
            'remove' => self::removeComponent($schema, $operation['id'] ?? ''),
            'replace' => self::replaceComponent($schema, $operation),
            'update' => self::updateComponent($schema, $operation),
            'move' => self::moveComponent($schema, $operation),
            'appendColumn' => self::appendTableColumn($schema, $operation),
            'updateRowAction' => self::updateRowAction($schema, $operation),
            default => throw new \InvalidArgumentException("Operação de patch desconhecida: {$action}"),
        };
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $operation
     */
    private static function addComponent(array $schema, array $operation): array
    {
        $parentId = $operation['parentId'] ?? 'page-root';
        $component = $operation['component'] ?? null;

        if (! is_array($component)) {
            return $schema;
        }

        return self::mapComponents($schema, function (array $node) use ($parentId, $component) {
            if (($node['id'] ?? null) !== $parentId) {
                return $node;
            }

            $node['components'] ??= [];
            $node['components'][] = $component;

            return $node;
        });
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private static function removeComponent(array $schema, string $id): array
    {
        if ($id === '') {
            return $schema;
        }

        return self::mapComponents($schema, function (array $node) use ($id) {
            if (($node['id'] ?? null) === $id) {
                return null;
            }

            if (isset($node['components']) && is_array($node['components'])) {
                $node['components'] = array_values(array_filter(
                    $node['components'],
                    fn ($child) => is_array($child) && ($child['id'] ?? null) !== $id,
                ));
            }

            return $node;
        }, removeNull: true);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $operation
     */
    private static function replaceComponent(array $schema, array $operation): array
    {
        $id = $operation['id'] ?? '';
        $component = $operation['component'] ?? null;

        if ($id === '' || ! is_array($component)) {
            return $schema;
        }

        return self::mapComponents($schema, function (array $node) use ($id, $component) {
            if (($node['id'] ?? null) === $id) {
                return array_merge($node, $component, ['id' => $id]);
            }

            return $node;
        });
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $operation
     */
    private static function updateComponent(array $schema, array $operation): array
    {
        $id = $operation['id'] ?? '';
        $changes = $operation['changes'] ?? [];

        if ($id === '' || ! is_array($changes)) {
            return $schema;
        }

        return self::mapComponents($schema, function (array $node) use ($id, $changes) {
            if (($node['id'] ?? null) === $id) {
                return array_replace_recursive($node, $changes);
            }

            return $node;
        });
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $operation
     */
    private static function appendTableColumn(array $schema, array $operation): array
    {
        $id = $operation['id'] ?? '';
        $column = $operation['column'] ?? null;

        if ($id === '' || ! is_array($column)) {
            return $schema;
        }

        return self::mapComponents($schema, function (array $node) use ($id, $column) {
            if (($node['id'] ?? null) !== $id || ($node['type'] ?? null) !== 'table') {
                return $node;
            }

            $node['columns'] ??= [];
            $node['columns'][] = $column;

            return $node;
        });
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $operation
     */
    private static function updateRowAction(array $schema, array $operation): array
    {
        $tableId = $operation['tableId'] ?? $operation['id'] ?? '';
        $actionId = $operation['actionId'] ?? '';
        $changes = $operation['changes'] ?? null;

        if ($tableId === '' || $actionId === '' || ! is_array($changes)) {
            return $schema;
        }

        return self::mapComponents($schema, function (array $node) use ($tableId, $actionId, $changes) {
            if (($node['id'] ?? null) !== $tableId || ($node['type'] ?? null) !== 'table') {
                return $node;
            }

            foreach ($node['columns'] ?? [] as $columnIndex => $column) {
                if (! is_array($column)) {
                    continue;
                }

                if (($column['type'] ?? '') !== 'actions' && ($column['field'] ?? '') !== 'actions') {
                    continue;
                }

                foreach ($column['actions'] ?? [] as $actionIndex => $rowAction) {
                    if (! is_array($rowAction) || ($rowAction['id'] ?? '') !== $actionId) {
                        continue;
                    }

                    $node['columns'][$columnIndex]['actions'][$actionIndex] = array_replace_recursive(
                        $rowAction,
                        $changes,
                    );
                }
            }

            return $node;
        });
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $operation
     */
    private static function moveComponent(array $schema, array $operation): array
    {
        $id = $operation['id'] ?? '';
        $parentId = $operation['parentId'] ?? 'page-root';
        $index = $operation['index'] ?? null;

        if ($id === '') {
            return $schema;
        }

        $component = self::findComponent($schema, $id);

        if ($component === null) {
            return $schema;
        }

        $schema = self::removeComponent($schema, $id);

        $operation = [
            'action' => 'add',
            'parentId' => $parentId,
            'component' => $component,
        ];

        $schema = self::addComponent($schema, $operation);

        if ($index !== null && isset($schema['layout']['components'])) {
            // Reorder within parent if needed — simplified for MVP
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    private static function findComponent(array $schema, string $id): ?array
    {
        $found = null;

        self::mapComponents($schema, function (array $node) use ($id, &$found) {
            if (($node['id'] ?? null) === $id) {
                $found = $node;
            }

            return $node;
        });

        return $found;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  callable(array<string, mixed>): (?array<string, mixed>)  $callback
     * @return array<string, mixed>
     */
    private static function mapComponents(array $schema, callable $callback, bool $removeNull = false): array
    {
        $walk = function (array $node) use (&$walk, $callback, $removeNull) {
            $node = $callback($node);

            if ($removeNull && $node === null) {
                return null;
            }

            if (isset($node['components']) && is_array($node['components'])) {
                $node['components'] = array_values(array_filter(array_map(function ($child) use (&$walk, $removeNull) {
                    if (! is_array($child)) {
                        return $child;
                    }

                    $result = $walk($child);

                    return $removeNull && $result === null ? null : $result;
                }, $node['components'])));
            }

            if (isset($node['layout']['components']) && is_array($node['layout']['components'])) {
                $node['layout']['components'] = array_values(array_filter(array_map(function ($child) use (&$walk, $removeNull) {
                    if (! is_array($child)) {
                        return $child;
                    }

                    $result = $walk($child);

                    return $removeNull && $result === null ? null : $result;
                }, $node['layout']['components'])));
            }

            return $node;
        };

        return $walk($schema) ?? $schema;
    }
}
