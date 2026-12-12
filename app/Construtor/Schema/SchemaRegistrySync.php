<?php

namespace App\Construtor\Schema;

use App\Models\ConstrutorSchemaTable;

class SchemaRegistrySync
{
    public function __construct(
        private readonly SchemaArtifactsStorage $storage,
    ) {}

    public function sync(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        try {
            $tables = ConstrutorSchemaTable::query()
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
                ->all();
        } catch (\Throwable) {
            $tables = [];
        }

        $this->storage->writeSchemaJson([
            'tables' => $tables,
            'updated_at' => now()->toIso8601String(),
        ]);
    }
}
