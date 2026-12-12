<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SchemaCheckCommentsCommand extends Command
{
    protected $signature = 'schema:check-comments
                            {--tenant= : ID do tenant (ex.: demo)}
                            {--domain= : Domínio específico do manifesto}';

    protected $description = 'Valida se colunas de negócio tenant possuem COLUMN_COMMENT no banco';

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
            return $this->checkTenantSchema();
        } finally {
            tenancy()->end();
        }
    }

    private function checkTenantSchema(): int
    {
        $driver = DB::connection()->getDriverName();

        if ($driver !== 'mysql') {
            $this->warn('Driver '.$driver.' — validação via INFORMATION_SCHEMA requer MySQL. Use Sail localmente.');

            return $this->checkMigrationFilesStatic();
        }

        $expectedTables = $this->manifestTables();
        $skipColumns = config('schema_comments.skip_columns', []);
        $technicalTables = array_flip(config('schema_comments.technical_tables', []));
        $schema = DB::connection()->getDatabaseName();
        $missing = [];

        foreach ($expectedTables as $table) {
            if (isset($technicalTables[$table])) {
                continue;
            }

            $columns = DB::select(
                'SELECT COLUMN_NAME, COLUMN_COMMENT
                 FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
                 ORDER BY ORDINAL_POSITION',
                [$schema, $table],
            );

            if ($columns === []) {
                continue;
            }

            foreach ($columns as $column) {
                if (in_array($column->COLUMN_NAME, $skipColumns, true)) {
                    continue;
                }

                if (trim((string) $column->COLUMN_COMMENT) === '') {
                    $missing[] = "{$table}.{$column->COLUMN_NAME}";
                }
            }
        }

        if ($missing !== []) {
            $this->error('Colunas sem comentário ('.count($missing).'):');

            foreach ($missing as $item) {
                $this->line(" - {$item}");
            }

            return self::FAILURE;
        }

        $this->info('Todas as colunas de negócio possuem comentário.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function manifestTables(): array
    {
        $domains = config('schema_comments.domains', []);

        if ($domain = $this->option('domain')) {
            $domains = array_intersect_key($domains, [$domain => true]);
        }

        return collect($domains)->flatten()->unique()->values()->all();
    }

    private function checkMigrationFilesStatic(): int
    {
        $path = database_path('migrations/tenant');
        $files = glob($path.'/*.php') ?: [];
        $issues = [];
        $technicalTables = array_flip(config('schema_comments.technical_tables', []));

        foreach ($files as $file) {
            $content = file_get_contents($file) ?: '';

            if (! str_contains($content, 'function up(')) {
                continue;
            }

            if (! preg_match('/function up\(\).*?(?=function down\(|\Z)/s', $content, $upMatch)) {
                continue;
            }

            $upContent = $upMatch[0];

            if (preg_match_all('/\$table->(?:string|uuid|boolean|integer|bigInteger|unsignedTinyInteger|unsignedSmallInteger|unsignedInteger|unsignedBigInteger|decimal|text|json|foreignUuid|foreignId|timestamp|date|enum)\([^)]+\)(?:(?!->comment\()[\s\S])*?;/m', $upContent, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as $definitionMatch) {
                    $definition = $definitionMatch[0];
                    $offset = $definitionMatch[1];

                    if (str_contains($definition, '->comment(')) {
                        continue;
                    }

                    if (! preg_match('/\$table->(\w+)\([\'"](\w+)[\'"]/', $definition, $colMatch)) {
                        continue;
                    }

                    $column = $colMatch[2];

                    if (in_array($column, config('schema_comments.skip_columns', []), true)) {
                        continue;
                    }

                    $table = $this->resolveTableForMigrationOffset($upContent, $offset);

                    if ($table === null || isset($technicalTables[$table])) {
                        continue;
                    }

                    $issues[] = basename($file).": {$table}.{$column}";
                }
            }
        }

        if ($issues !== []) {
            $this->error('Definições de coluna sem ->comment() ('.count($issues).'):');

            foreach (array_slice($issues, 0, 20) as $issue) {
                $this->line(" - {$issue}");
            }

            return self::FAILURE;
        }

        $this->info('Migrations tenant passaram na verificação estática de comentários.');

        return self::SUCCESS;
    }

    private function resolveTableForMigrationOffset(string $upContent, int $offset): ?string
    {
        $before = substr($upContent, 0, $offset);

        if (! preg_match_all("/Schema::(?:create|table)\(\s*['\"]([\w]+)['\"]/", $before, $tables)) {
            return null;
        }

        return $tables[1][array_key_last($tables[1])] ?? null;
    }
}
