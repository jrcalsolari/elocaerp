<?php

namespace App\Construtor\Schema;

use App\Models\ConstrutorSchemaTable;
use Illuminate\Support\Str;

class SchemaOperationValidator
{
    /**
     * @param  list<array<string, mixed>>  $operations
     * @return list<string>
     */
    public function validate(array $operations): array
    {
        $errors = [];

        if ($operations === []) {
            return [];
        }

        $existingSlugs = $this->existingSlugs();
        $existingTables = $this->existingTableNames();
        $pendingSlugs = [];

        foreach ($operations as $index => $operation) {
            if (! is_array($operation)) {
                $errors[] = "Operação #{$index}: formato inválido.";

                continue;
            }

            $action = $operation['action'] ?? null;

            if ($action === 'create_table') {
                $errors = array_merge(
                    $errors,
                    $this->validateCreateTable($operation, $existingSlugs, $pendingSlugs, $existingTables),
                );

                $slug = (string) ($operation['slug'] ?? '');
                if ($slug !== '') {
                    $pendingSlugs[] = $slug;
                }
            } elseif ($action === 'alter_table') {
                $errors = array_merge(
                    $errors,
                    $this->validateAlterTable($operation, $existingSlugs, $pendingSlugs),
                );
            } else {
                $errors[] = "Operação #{$index}: action \"{$action}\" não suportada.";
            }
        }

        $maxTables = (int) config('construtor.schema_store.max_tables_per_tenant', 50);
        $createCount = collect($operations)->where('action', 'create_table')->count();
        $currentCount = count($existingSlugs);

        if ($currentCount + $createCount > $maxTables) {
            $errors[] = "Limite de {$maxTables} tabelas extensão por tenant excedido.";
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $operation
     * @param  list<string>  $existingSlugs
     * @param  list<string>  $pendingSlugs
     * @param  list<string>  $existingTables
     * @return list<string>
     */
    private function validateCreateTable(
        array $operation,
        array $existingSlugs,
        array $pendingSlugs,
        array $existingTables,
    ): array {
        $errors = [];
        $slug = (string) ($operation['slug'] ?? '');
        $label = (string) ($operation['label'] ?? '');
        $tableName = $this->physicalTableName($slug);

        if (! $this->isValidSlug($slug)) {
            $errors[] = "Slug inválido \"{$slug}\". Use apenas letras minúsculas, números e underscore.";
        }

        if ($label === '') {
            $errors[] = "Tabela \"{$slug}\": label é obrigatório.";
        }

        if (in_array($slug, $existingSlugs, true) || in_array($slug, $pendingSlugs, true)) {
            $errors[] = "Tabela \"{$slug}\" já existe.";
        }

        if (in_array($tableName, $existingTables, true)) {
            $errors[] = "Nome físico \"{$tableName}\" já existe.";
        }

        if ($this->isCoreTable($slug) || $this->isCoreTable($tableName)) {
            $errors[] = "Não é permitido criar tabela com nome reservado do ERP: {$slug}.";
        }

        $columns = $operation['columns'] ?? [];

        if (! is_array($columns) || $columns === []) {
            $errors[] = "Tabela \"{$slug}\": informe ao menos uma coluna.";

            return $errors;
        }

        $errors = array_merge($errors, $this->validateColumns($slug, $columns, $existingSlugs, $pendingSlugs));

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $operation
     * @param  list<string>  $existingSlugs
     * @param  list<string>  $pendingSlugs
     * @return list<string>
     */
    private function validateAlterTable(array $operation, array $existingSlugs, array $pendingSlugs): array
    {
        $errors = [];
        $slug = (string) ($operation['slug'] ?? '');

        if (! $this->isValidSlug($slug)) {
            return ["Slug inválido \"{$slug}\"."];
        }

        if (! in_array($slug, $existingSlugs, true) && ! in_array($slug, $pendingSlugs, true)) {
            return ["Tabela \"{$slug}\" não existe para alteração."];
        }

        $addColumns = $operation['add_columns'] ?? [];

        if (! is_array($addColumns) || $addColumns === []) {
            return ["Alteração em \"{$slug}\": informe add_columns."];
        }

        $registry = ConstrutorSchemaTable::query()->where('slug', $slug)->first();
        $currentColumns = $registry?->columns() ?? [];
        $currentCount = count($currentColumns);
        $maxColumns = (int) config('construtor.schema_store.max_columns_per_table', 40);

        if ($currentCount + count($addColumns) > $maxColumns) {
            $errors[] = "Tabela \"{$slug}\": limite de {$maxColumns} colunas excedido.";
        }

        $existingColumnNames = collect($currentColumns)->pluck('name')->all();
        $errors = array_merge(
            $errors,
            $this->validateColumns($slug, $addColumns, $existingSlugs, $pendingSlugs, $existingColumnNames),
        );

        return $errors;
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @param  list<string>  $existingSlugs
     * @param  list<string>  $pendingSlugs
     * @param  list<string>  $existingColumnNames
     * @return list<string>
     */
    private function validateColumns(
        string $slug,
        array $columns,
        array $existingSlugs,
        array $pendingSlugs,
        array $existingColumnNames = [],
    ): array {
        $errors = [];
        $maxColumns = (int) config('construtor.schema_store.max_columns_per_table', 40);

        if (count($columns) > $maxColumns) {
            $errors[] = "Tabela \"{$slug}\": máximo de {$maxColumns} colunas por operação.";

            return $errors;
        }

        $seen = $existingColumnNames;
        $allowedTypes = config('construtor.schema_store.allowed_column_types', []);
        $reserved = ['id', 'created_at', 'updated_at', 'deleted_at'];

        foreach ($columns as $index => $column) {
            if (! is_array($column)) {
                $errors[] = "Tabela \"{$slug}\": coluna #{$index} inválida.";

                continue;
            }

            $name = (string) ($column['name'] ?? '');
            $type = (string) ($column['type'] ?? '');

            if ($name === '' || ! preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                $errors[] = "Tabela \"{$slug}\": nome de coluna inválido \"{$name}\".";

                continue;
            }

            if (in_array($name, $reserved, true)) {
                $errors[] = "Tabela \"{$slug}\": coluna \"{$name}\" é reservada.";

                continue;
            }

            if (in_array($name, $seen, true)) {
                $errors[] = "Tabela \"{$slug}\": coluna \"{$name}\" duplicada.";

                continue;
            }

            $seen[] = $name;

            if (! in_array($type, $allowedTypes, true)) {
                $errors[] = "Tabela \"{$slug}\": tipo \"{$type}\" não permitido em \"{$name}\".";

                continue;
            }

            if (isset($column['fk'])) {
                $fkError = $this->validateForeignKey($slug, $name, (string) $column['fk'], $existingSlugs, $pendingSlugs);

                if ($fkError !== null) {
                    $errors[] = $fkError;
                }
            }
        }

        return $errors;
    }

    /**
     * @param  list<string>  $existingSlugs
     * @param  list<string>  $pendingSlugs
     */
    private function validateForeignKey(
        string $slug,
        string $column,
        string $fk,
        array $existingSlugs,
        array $pendingSlugs,
    ): ?string {
        if (! preg_match('/^([a-z][a-z0-9_]*)\.id$/', $fk, $matches)) {
            return "Tabela \"{$slug}\": FK \"{$fk}\" em \"{$column}\" deve ser tabela.id.";
        }

        $targetTable = $matches[1];
        $allowed = config('construtor.schema_store.allowed_fk_tables', []);

        if (in_array($targetTable, $allowed, true)) {
            return null;
        }

        if (in_array($targetTable, $existingSlugs, true) || in_array($targetTable, $pendingSlugs, true)) {
            return null;
        }

        if (str_starts_with($targetTable, config('construtor.schema_store.table_prefix', 'ext_'))) {
            $targetSlug = Str::after($targetTable, config('construtor.schema_store.table_prefix', 'ext_'));

            if (in_array($targetSlug, $existingSlugs, true) || in_array($targetSlug, $pendingSlugs, true)) {
                return null;
            }

            return "Tabela \"{$slug}\": FK para \"{$targetTable}\" referencia tabela extensão inexistente.";
        }

        return "Tabela \"{$slug}\": FK \"{$fk}\" não permitida — somente tabelas ERP allowlist ou ext_*.";
    }

    public function isValidSlug(string $slug): bool
    {
        $pattern = (string) config('construtor.schema_store.slug_pattern', '/^[a-z][a-z0-9_]*$/');

        return $slug !== '' && preg_match($pattern, $slug) === 1;
    }

    public function physicalTableName(string $slug): string
    {
        return config('construtor.schema_store.table_prefix', 'ext_').$slug;
    }

    /**
     * @return list<string>
     */
    private function existingSlugs(): array
    {
        if (! tenancy()->initialized) {
            return [];
        }

        try {
            return ConstrutorSchemaTable::query()->pluck('slug')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    private function existingTableNames(): array
    {
        if (! tenancy()->initialized) {
            return [];
        }

        try {
            return ConstrutorSchemaTable::query()->pluck('table_name')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private function isCoreTable(string $name): bool
    {
        $normalized = str_starts_with($name, config('construtor.schema_store.table_prefix', 'ext_'))
            ? Str::after($name, config('construtor.schema_store.table_prefix', 'ext_'))
            : $name;

        $core = [
            'partners', 'products', 'commercial_documents', 'financial_titles',
            'users', 'branches', 'warehouses', 'construtor_pages',
        ];

        return in_array($normalized, $core, true);
    }
}
