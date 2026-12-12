<?php

namespace App\Construtor\Schema;

use Illuminate\Support\Facades\Artisan;

class ConstrutorSchemaMigrationRunner
{
    public function __construct(
        private readonly SchemaArtifactsStorage $storage,
    ) {}

    public function runPending(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $path = $this->storage->migrationsPath();

        if (! is_dir($path) || $this->storage->migrationFiles() === []) {
            return;
        }

        Artisan::call('migrate', [
            '--path' => $path,
            '--realpath' => true,
            '--force' => true,
        ]);
    }
}
