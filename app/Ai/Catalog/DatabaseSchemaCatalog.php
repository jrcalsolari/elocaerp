<?php

namespace App\Ai\Catalog;

use App\Support\Schema\ColumnCommentParser;
use Illuminate\Support\Facades\DB;

final class DatabaseSchemaCatalog
{
    /**
     * @param  list<string>|null  $rootTables
     * @return array<string, mixed>
     */
    public function resolveGraph(
        string $domain,
        ?int $maxDepth = null,
        ?array $rootTables = null,
    ): array {
        $graphConfig = config('schema_comments.graph', []);
        $maxDepth = min(
            $maxDepth ?? (int) ($graphConfig['default_max_depth'] ?? 2),
            (int) ($graphConfig['max_depth_cap'] ?? 4),
        );

        $rootTables = $rootTables
            ?? ($graphConfig['root_tables'][$domain] ?? [$domain]);

        $skipTables = array_flip($graphConfig['skip_related_tables'] ?? []);
        $skipColumns = array_flip(config('schema_comments.skip_columns', []));

        $driver = DB::connection()->getDriverName();
        $schemaName = $this->resolveSchemaName($driver);

        $visited = [];
        $tables = [];
        $edges = [];
        $queue = [];

        foreach ($rootTables as $table) {
            $queue[] = ['table' => $table, 'depth' => 0];
        }

        while ($queue !== []) {
            $item = array_shift($queue);
            $tableName = $item['table'];
            $depth = $item['depth'];

            if (isset($visited[$tableName])) {
                continue;
            }

            $visited[$tableName] = true;

            if (isset($skipTables[$tableName]) && $depth > 0) {
                $tables[$tableName] = [
                    'comment' => null,
                    'depth' => $depth,
                    'relation_only' => true,
                    'columns' => [],
                ];

                continue;
            }

            if (! $this->tableExists($driver, $schemaName, $tableName)) {
                continue;
            }

            $fullSchema = $depth < $maxDepth;

            if ($fullSchema) {
                $tables[$tableName] = [
                    'comment' => $this->loadTableComment($driver, $schemaName, $tableName),
                    'depth' => $depth,
                    'columns' => $this->loadColumns($driver, $schemaName, $tableName, $skipColumns),
                ];
            } else {
                $tables[$tableName] = [
                    'comment' => $this->loadTableComment($driver, $schemaName, $tableName),
                    'depth' => $depth,
                    'relation_only' => true,
                    'columns' => [],
                ];
            }

            $foreignKeys = $this->loadForeignKeys($driver, $schemaName, $tableName);

            foreach ($foreignKeys['outbound'] as $fk) {
                $edge = [
                    'from' => "{$tableName}.{$fk['column']}",
                    'to' => "{$fk['referenced_table']}.{$fk['referenced_column']}",
                    'cardinality' => 'many_to_one',
                    'label' => $this->edgeLabel($tables, $tableName, $fk['column']),
                ];
                $edges[] = $edge;

                if ($depth + 1 <= $maxDepth && ! isset($visited[$fk['referenced_table']])) {
                    $queue[] = ['table' => $fk['referenced_table'], 'depth' => $depth + 1];
                }
            }

            foreach ($foreignKeys['inbound'] as $fk) {
                $edges[] = [
                    'from' => "{$fk['table']}.{$fk['column']}",
                    'to' => "{$tableName}.{$fk['referenced_column']}",
                    'cardinality' => 'many_to_one',
                    'label' => $this->edgeLabel($tables, $fk['table'], $fk['column']),
                ];

                if ($depth + 1 <= $maxDepth && ! isset($visited[$fk['table']])) {
                    $queue[] = ['table' => $fk['table'], 'depth' => $depth + 1];
                }
            }

            if ($fullSchema) {
                foreach ($tables[$tableName]['columns'] as $column) {
                    $parsed = $column['parsed'];

                    if ($parsed['foreign_key'] !== null) {
                        [$refTable] = explode('.', $parsed['foreign_key']);
                        if ($depth + 1 <= $maxDepth && ! isset($visited[$refTable])) {
                            $queue[] = ['table' => $refTable, 'depth' => $depth + 1];
                        }
                    }
                }
            }
        }

        $edges = $this->dedupeEdges($edges);

        return [
            'domain' => $domain,
            'root_tables' => array_values($rootTables),
            'max_depth' => $maxDepth,
            'graph' => [
                'edges' => $edges,
            ],
            'tables' => $tables,
        ];
    }

    /**
     * @param  array<string, true>  $skipColumns
     * @return list<array<string, mixed>>
     */
    private function loadColumns(string $driver, string $schemaName, string $tableName, array $skipColumns): array
    {
        if ($driver === 'mysql') {
            $rows = DB::select(
                'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_COMMENT
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
                 ORDER BY ORDINAL_POSITION',
                [$schemaName, $tableName],
            );

            $columns = [];

            foreach ($rows as $row) {
                if (isset($skipColumns[$row->COLUMN_NAME])) {
                    continue;
                }

                $parsed = ColumnCommentParser::parse($row->COLUMN_COMMENT);

                $columns[] = [
                    'name' => $row->COLUMN_NAME,
                    'db_type' => $row->COLUMN_TYPE,
                    'nullable' => $row->IS_NULLABLE === 'YES',
                    'comment' => $row->COLUMN_COMMENT,
                    'parsed' => $parsed,
                ];
            }

            return $columns;
        }

        $rows = DB::select("PRAGMA table_info(`{$tableName}`)");
        $columns = [];

        foreach ($rows as $row) {
            if (isset($skipColumns[$row->name])) {
                continue;
            }

            $columns[] = [
                'name' => $row->name,
                'db_type' => $row->type,
                'nullable' => (int) $row->notnull === 0,
                'comment' => '',
                'parsed' => ColumnCommentParser::parse(null),
            ];
        }

        return $columns;
    }

    private function loadTableComment(string $driver, string $schemaName, string $tableName): ?string
    {
        if ($driver !== 'mysql') {
            return null;
        }

        $row = DB::selectOne(
            'SELECT TABLE_COMMENT FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$schemaName, $tableName],
        );

        $comment = trim((string) ($row->TABLE_COMMENT ?? ''));

        return $comment !== '' ? $comment : null;
    }

    /**
     * @return array{outbound: list<array<string, string>>, inbound: list<array<string, string>>}
     */
    private function loadForeignKeys(string $driver, string $schemaName, string $tableName): array
    {
        if ($driver === 'mysql') {
            $outbound = DB::select(
                'SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
                 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
                [$schemaName, $tableName],
            );

            $inbound = DB::select(
                'SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_COLUMN_NAME
                 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME = ?',
                [$schemaName, $tableName],
            );

            return [
                'outbound' => array_map(fn ($row) => [
                    'column' => $row->COLUMN_NAME,
                    'referenced_table' => $row->REFERENCED_TABLE_NAME,
                    'referenced_column' => $row->REFERENCED_COLUMN_NAME,
                ], $outbound),
                'inbound' => array_map(fn ($row) => [
                    'table' => $row->TABLE_NAME,
                    'column' => $row->COLUMN_NAME,
                    'referenced_column' => $row->REFERENCED_COLUMN_NAME,
                ], $inbound),
            ];
        }

        $outbound = [];
        $rows = DB::select("PRAGMA foreign_key_list(`{$tableName}`)");

        foreach ($rows as $row) {
            $outbound[] = [
                'column' => $row->from,
                'referenced_table' => $row->table,
                'referenced_column' => $row->to,
            ];
        }

        $inbound = [];
        $allTables = DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");

        foreach ($allTables as $candidate) {
            if ($candidate->name === $tableName) {
                continue;
            }

            $candidateFks = DB::select("PRAGMA foreign_key_list(`{$candidate->name}`)");

            foreach ($candidateFks as $fk) {
                if ($fk->table === $tableName) {
                    $inbound[] = [
                        'table' => $candidate->name,
                        'column' => $fk->from,
                        'referenced_column' => $fk->to,
                    ];
                }
            }
        }

        return ['outbound' => $outbound, 'inbound' => $inbound];
    }

    private function tableExists(string $driver, string $schemaName, string $tableName): bool
    {
        if ($driver === 'mysql') {
            $row = DB::selectOne(
                'SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? LIMIT 1',
                [$schemaName, $tableName],
            );

            return $row !== null;
        }

        $row = DB::selectOne(
            "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1",
            [$tableName],
        );

        return $row !== null;
    }

    private function resolveSchemaName(string $driver): string
    {
        if ($driver === 'mysql') {
            return DB::connection()->getDatabaseName();
        }

        return DB::connection()->getDatabaseName();
    }

    /**
     * @param  array<string, array<string, mixed>>  $tables
     */
    private function edgeLabel(array $tables, string $tableName, string $columnName): string
    {
        foreach ($tables[$tableName]['columns'] ?? [] as $column) {
            if ($column['name'] === $columnName && ($column['parsed']['purpose'] ?? '') !== '') {
                return $column['parsed']['purpose'];
            }
        }

        return "{$tableName}.{$columnName}";
    }

    /**
     * @param  list<array<string, string>>  $edges
     * @return list<array<string, string>>
     */
    private function dedupeEdges(array $edges): array
    {
        $seen = [];
        $result = [];

        foreach ($edges as $edge) {
            $key = $edge['from'].'|'.$edge['to'];

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $result[] = $edge;
        }

        return $result;
    }
}
