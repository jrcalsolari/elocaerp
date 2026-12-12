<?php

namespace App\Ai\Support\ErpDataQuery;

use App\Models\User;
use App\Support\Schema\ColumnCommentParser;
use Illuminate\Support\Facades\Schema;

/**
 * Allowlist, colunas e relações (FK reais + FK lógicas dos comentários) que a IA pode consultar.
 */
final class ErpDataQueryCatalog
{
    /** @var array<string, list<array{name: string, type: string, comment: string}>> */
    private array $columnsCache = [];

    /** @var array<string, list<array{column: string, table: string, foreign_column: string}>> */
    private array $foreignKeysCache = [];

    public function isAllowed(string $table): bool
    {
        return array_key_exists($table, $this->tables()) && Schema::hasTable($table);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function tables(): array
    {
        return (array) config('ai_data_query.tables', []);
    }

    /**
     * @return array<string, mixed>
     */
    public function tableConfig(string $table): array
    {
        return (array) ($this->tables()[$table] ?? []);
    }

    /**
     * @return array{column: string, enum: ?string, permissions: array<string, string|list<string>>}|null
     */
    public function discriminator(string $table): ?array
    {
        $config = config("ai_data_query.discriminators.{$table}");

        return is_array($config) ? $config : null;
    }

    /**
     * Colunas visíveis (sem as negadas).
     *
     * @return list<array{name: string, type: string, comment: string}>
     */
    public function columns(string $table): array
    {
        if (! isset($this->columnsCache[$table])) {
            $this->columnsCache[$table] = array_values(array_map(
                fn (array $column) => [
                    'name' => (string) $column['name'],
                    'type' => (string) ($column['type_name'] ?? $column['type'] ?? ''),
                    'comment' => (string) ($column['comment'] ?? ''),
                ],
                array_filter(
                    Schema::getColumns($table),
                    fn (array $column) => ! $this->isDeniedColumn((string) $column['name']),
                ),
            ));
        }

        return $this->columnsCache[$table];
    }

    public function hasColumn(string $table, string $column): bool
    {
        foreach ($this->columns($table) as $definition) {
            if ($definition['name'] === $column) {
                return true;
            }
        }

        return false;
    }

    public function hasRawColumn(string $table, string $column): bool
    {
        return Schema::hasColumn($table, $column);
    }

    public function isDeniedColumn(string $column): bool
    {
        foreach ((array) config('ai_data_query.denied_columns', []) as $pattern) {
            if (fnmatch((string) $pattern, strtolower($column))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Relações de saída da tabela: FKs físicas e FKs lógicas declaradas no comentário da coluna.
     *
     * @return list<array{column: string, table: string, foreign_column: string}>
     */
    public function foreignKeys(string $table): array
    {
        if (isset($this->foreignKeysCache[$table])) {
            return $this->foreignKeysCache[$table];
        }

        $edges = [];

        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            $columns = (array) ($foreignKey['columns'] ?? []);
            $foreignColumns = (array) ($foreignKey['foreign_columns'] ?? []);

            if (count($columns) !== 1 || count($foreignColumns) !== 1) {
                continue;
            }

            $edges[] = [
                'column' => (string) $columns[0],
                'table' => (string) $foreignKey['foreign_table'],
                'foreign_column' => (string) $foreignColumns[0],
            ];
        }

        foreach ($this->columns($table) as $column) {
            $parsed = ColumnCommentParser::parse($column['comment']);
            $reference = $parsed['foreign_key'] ?? $parsed['logical_foreign_key'];

            if ($reference === null) {
                continue;
            }

            [$foreignTable, $foreignColumn] = explode('.', $reference, 2);
            $edges[] = ['column' => $column['name'], 'table' => $foreignTable, 'foreign_column' => $foreignColumn];
        }

        return $this->foreignKeysCache[$table] = $edges;
    }

    /**
     * Verdadeiro quando existe FK ligando `a.aColumn` a `b.bColumn` (em qualquer direção).
     */
    public function isRelated(string $tableA, string $columnA, string $tableB, string $columnB): bool
    {
        foreach ($this->foreignKeys($tableA) as $edge) {
            if ($edge['column'] === $columnA && $edge['table'] === $tableB && $edge['foreign_column'] === $columnB) {
                return true;
            }
        }

        foreach ($this->foreignKeys($tableB) as $edge) {
            if ($edge['column'] === $columnB && $edge['table'] === $tableA && $edge['foreign_column'] === $columnA) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  string|list<string>|null  $permission
     */
    public function userHasAny(User $user, string|array|null $permission): bool
    {
        if ($permission === null || $permission === [] || $permission === '') {
            return true;
        }

        foreach ((array) $permission as $candidate) {
            if ($user->can($candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tabelas que o usuário pode consultar diretamente (sem considerar o filtro de tipo).
     *
     * @return list<string>
     */
    public function tablesVisibleTo(User $user): array
    {
        $visible = [];

        foreach ($this->tables() as $table => $config) {
            if (isset($config['requires'])) {
                $parent = (string) $config['requires'];

                if (in_array($parent, $visible, true)) {
                    $visible[] = $table;
                }

                continue;
            }

            if (! empty($config['discriminated'])) {
                $permissions = $this->discriminator($table)['permissions'] ?? [];

                foreach ($permissions as $permission) {
                    if ($this->userHasAny($user, $permission)) {
                        $visible[] = $table;
                        break;
                    }
                }

                continue;
            }

            if ($this->userHasAny($user, $config['permission'] ?? null)) {
                $visible[] = $table;
            }
        }

        return $visible;
    }
}
