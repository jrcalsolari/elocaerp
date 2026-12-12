<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchemaCheckUniquesCommand extends Command
{
    protected $signature = 'schema:check-uniques
                            {--tenant= : ID do tenant (ex.: demo)}';

    protected $description = 'Valida se índices UNIQUE esperados (RN-UNQ) existem no schema tenant';

    public function handle(): int
    {
        $tenantId = $this->option('tenant');

        if ($tenantId === null) {
            $this->error('Informe --tenant=demo (ou outro ID).');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null) {
            $this->error("Tenant [{$tenantId}] não encontrado.");

            return self::FAILURE;
        }

        tenancy()->initialize($tenant);

        try {
            return $this->checkUniques();
        } finally {
            tenancy()->end();
        }
    }

    private function checkUniques(): int
    {
        $expected = config('schema_uniques', []);
        $missing = [];
        $driver = DB::connection()->getDriverName();

        foreach ($expected as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $missing[] = "{$table} (tabela ausente)";

                continue;
            }

            foreach ($columns as $columnSpec => $rn) {
                if (! $this->hasUniqueIndex($table, $columnSpec, $driver)) {
                    $missing[] = "{$table}.{$columnSpec} ({$rn})";
                }
            }
        }

        if ($missing !== []) {
            $this->error('Índices UNIQUE ausentes:');
            foreach ($missing as $item) {
                $this->line("  - {$item}");
            }

            return self::FAILURE;
        }

        $this->info('Todos os índices UNIQUE RN-UNQ estão presentes.');

        return self::SUCCESS;
    }

    private function hasUniqueIndex(string $table, string $columnSpec, string $driver): bool
    {
        $columns = array_map('trim', explode(',', $columnSpec));

        if ($driver === 'mysql') {
            return $this->mysqlHasUniqueIndex($table, $columns);
        }

        if ($driver === 'sqlite') {
            return $this->sqliteHasUniqueIndex($table, $columns);
        }

        $this->warn("Driver {$driver} — verificação limitada via Schema::getIndexes.");

        return collect(Schema::getIndexes($table))
            ->contains(fn (array $index) => ($index['unique'] ?? false)
                && array_values($index['columns'] ?? []) === $columns);
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function mysqlHasUniqueIndex(string $table, array $columns): bool
    {
        $schema = DB::connection()->getDatabaseName();
        $indexes = DB::select(
            'SELECT INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
             FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
             GROUP BY INDEX_NAME, NON_UNIQUE',
            [$schema, $table],
        );

        foreach ($indexes as $index) {
            if ((int) $index->NON_UNIQUE !== 0) {
                continue;
            }

            $indexColumns = explode(',', (string) $index->cols);

            if ($indexColumns === $columns) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function sqliteHasUniqueIndex(string $table, array $columns): bool
    {
        $indexes = DB::select("PRAGMA index_list('{$table}')");

        foreach ($indexes as $index) {
            if ((int) ($index->unique ?? 0) !== 1) {
                continue;
            }

            $indexColumns = collect(DB::select("PRAGMA index_info('{$index->name}')"))
                ->sortBy('seqno')
                ->pluck('name')
                ->values()
                ->all();

            if ($indexColumns === $columns) {
                return true;
            }
        }

        return false;
    }
}
