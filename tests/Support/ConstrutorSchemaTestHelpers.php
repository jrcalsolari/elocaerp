<?php

use App\Construtor\Schema\SchemaArtifactsStorage;
use App\Models\ConstrutorSchemaTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function cleanupConstrutorSchemaArtifacts(): void
{
    $storage = app(SchemaArtifactsStorage::class);

    foreach ($storage->migrationFiles() as $file) {
        @unlink($file);
    }

    foreach (glob($storage->modelsPath().'/*.php') ?: [] as $modelFile) {
        @unlink($modelFile);
    }

    @unlink($storage->schemaJsonPath());

    if (Schema::hasTable('migrations')) {
        DB::connection('tenant')->table('migrations')
            ->where('migration', 'like', '%_construtor_%')
            ->delete();
    }

    if (Schema::hasTable('construtor_schema_tables')) {
        ConstrutorSchemaTable::query()->delete();
    }

    if (DB::connection('tenant')->getDriverName() === 'sqlite') {
        $tables = DB::connection('tenant')->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'ext_%'");

        foreach ($tables as $table) {
            DB::connection('tenant')->statement('DROP TABLE IF EXISTS '.$table->name);
        }

        return;
    }

    $tables = DB::connection('tenant')->select('SHOW TABLES');
    $key = 'Tables_in_'.DB::connection('tenant')->getDatabaseName();

    foreach ($tables as $table) {
        $name = $table->{$key} ?? null;
        if (is_string($name) && str_starts_with($name, 'ext_')) {
            DB::connection('tenant')->statement('DROP TABLE IF EXISTS `'.$name.'`');
        }
    }
}
