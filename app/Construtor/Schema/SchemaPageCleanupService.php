<?php

namespace App\Construtor\Schema;

use App\Construtor\Codegen\PageFileSyncService;
use App\Models\ConstrutorSchemaTable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SchemaPageCleanupService
{
    public function __construct(
        private readonly SchemaArtifactsStorage $storage,
        private readonly SchemaRegistrySync $registrySync,
        private readonly PageFileSyncService $pageFileSync,
    ) {}

    /**
     * Remove tabelas ext, registry, artifacts e arquivos de preview criados por uma página do construtor de telas.
     *
     * @return array{dropped_tables: list<string>, deleted_registry: int, removed_artifacts: list<string>}
     */
    public function purgeForPage(string $pageId): array
    {
        if (! tenancy()->initialized) {
            return [
                'dropped_tables' => [],
                'deleted_registry' => 0,
                'removed_artifacts' => [],
            ];
        }

        $tables = ConstrutorSchemaTable::query()
            ->where('created_by_page_id', $pageId)
            ->get();

        if ($tables->isEmpty()) {
            $this->pageFileSync->remove($pageId);
            $this->removePreviewDirectory($pageId);

            return [
                'dropped_tables' => [],
                'deleted_registry' => 0,
                'removed_artifacts' => [],
            ];
        }

        $dropped = [];
        $artifacts = [];

        DB::connection('tenant')->transaction(function () use ($tables, &$dropped, &$artifacts): void {
            foreach ($this->dropOrder($tables) as $table) {
                $physical = $table->table_name;

                if (Schema::connection('tenant')->hasTable($physical)) {
                    Schema::connection('tenant')->drop($physical);
                    $dropped[] = $physical;
                }

                $artifacts = array_merge($artifacts, $this->removeArtifactsForSlug($table->slug));
            }

            ConstrutorSchemaTable::query()
                ->whereIn('id', $tables->pluck('id'))
                ->delete();
        });

        $this->registrySync->sync();
        $this->pageFileSync->remove($pageId);
        $this->removePreviewDirectory($pageId);

        return [
            'dropped_tables' => $dropped,
            'deleted_registry' => $tables->count(),
            'removed_artifacts' => array_values(array_unique($artifacts)),
        ];
    }

    /**
     * @param  Collection<int, ConstrutorSchemaTable>  $tables
     * @return list<ConstrutorSchemaTable>
     */
    private function dropOrder(Collection $tables): array
    {
        $slugs = $tables->pluck('slug')->all();
        $dependencyWeight = [];

        foreach ($tables as $table) {
            $weight = 0;

            foreach ($table->columns() as $column) {
                $fk = $column['fk'] ?? null;

                if (! is_string($fk) || preg_match('/^([a-z][a-z0-9_]*)\.id$/', $fk, $matches) !== 1) {
                    continue;
                }

                $targetSlug = $matches[1];

                if (in_array($targetSlug, $slugs, true) && $targetSlug !== $table->slug) {
                    $weight++;
                }
            }

            $dependencyWeight[$table->slug] = $weight;
        }

        return $tables
            ->sortByDesc(fn (ConstrutorSchemaTable $table) => $dependencyWeight[$table->slug] ?? 0)
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function removeArtifactsForSlug(string $slug): array
    {
        $removed = [];

        foreach ($this->storage->migrationFiles() as $path) {
            if ($this->migrationMatchesSlug($path, $slug)) {
                @unlink($path);
                $removed[] = $path;
            }
        }

        if (Schema::connection('tenant')->hasTable('migrations')) {
            DB::connection('tenant')->table('migrations')
                ->where(function ($query) use ($slug): void {
                    $query->where('migration', 'like', '%_construtor_create_table_'.$slug)
                        ->orWhere('migration', 'like', '%_construtor_alter_table_'.$slug);
                })
                ->delete();
        }

        $modelPath = $this->storage->modelsPath().'/'.Str::studly($slug).'.php';

        if (File::exists($modelPath)) {
            @unlink($modelPath);
            $removed[] = $modelPath;
        }

        return $removed;
    }

    private function migrationMatchesSlug(string $path, string $slug): bool
    {
        $basename = basename($path, '.php');

        return str_ends_with($basename, '_'.$slug)
            && str_contains($basename, '_construtor_');
    }

    private function removePreviewDirectory(string $pageId): void
    {
        $previewDir = storage_path('app/construtor-preview/'.$pageId);

        if (File::isDirectory($previewDir)) {
            File::deleteDirectory($previewDir);
        }
    }
}
