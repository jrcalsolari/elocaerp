<?php

namespace App\Console\Commands;

use App\Construtor\Schema\ConstrutorSchemaMigrationRunner;
use App\Construtor\Schema\SchemaArtifactsStorage;
use App\Construtor\Schema\SchemaCompiler;
use App\Models\ConstrutorSchemaTable;
use App\Models\Tenant;
use Illuminate\Console\Command;

class ConstrutorSchemaSyncCommand extends Command
{
    protected $signature = 'construtor:schema-sync
                            {--tenant= : ID do tenant (default: todos)}';

    protected $description = 'Sincroniza migrations de schema Construtor do disco do tenant e aplica pendentes';

    public function handle(
        SchemaArtifactsStorage $storage,
        SchemaCompiler $compiler,
        ConstrutorSchemaMigrationRunner $migrationRunner,
    ): int {
        $tenantIds = $this->option('tenant')
            ? [(string) $this->option('tenant')]
            : Tenant::query()->pluck('id')->all();

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::query()->find($tenantId);

            if ($tenant === null) {
                $this->warn("Tenant {$tenantId} não encontrado.");

                continue;
            }

            tenancy()->initialize($tenant);
            $this->info("Sincronizando schema Construtor do tenant {$tenantId}...");

            $this->regenerateMissingArtifacts($storage, $compiler);
            $migrationRunner->runPending();

            tenancy()->end();
        }

        $this->info('Sync concluído.');

        return self::SUCCESS;
    }

    private function regenerateMissingArtifacts(SchemaArtifactsStorage $storage, SchemaCompiler $compiler): void
    {
        $storage->ensureDirectories();

        foreach (ConstrutorSchemaTable::query()->orderBy('slug')->get() as $table) {
            $modelPath = $storage->modelsPath().'/'.str($table->slug)->studly().'.php';

            if (! file_exists($modelPath)) {
                $storage->writeModelArtifact(
                    str($table->slug)->studly().'.php',
                    $compiler->compileModelArtifact($table->slug, $table->definition),
                );
            }
        }

        $payload = [
            'tables' => ConstrutorSchemaTable::query()
                ->orderBy('slug')
                ->get()
                ->map(fn (ConstrutorSchemaTable $table) => [
                    'slug' => $table->slug,
                    'table_name' => $table->table_name,
                    'label' => $table->label,
                    'definition' => $table->definition,
                    'revision' => $table->revision,
                ])
                ->values()
                ->all(),
            'updated_at' => now()->toIso8601String(),
        ];

        $storage->writeSchemaJson($payload);
    }
}
