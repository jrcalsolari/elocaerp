<?php

namespace App\Construtor\Schema;

use App\Models\ConstrutorPage;
use App\Models\ConstrutorSchemaTable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SchemaApplyService
{
    public function __construct(
        private readonly SchemaOperationValidator $validator,
        private readonly SchemaCompiler $compiler,
        private readonly SchemaArtifactsStorage $storage,
        private readonly ConstrutorSchemaMigrationRunner $migrationRunner,
        private readonly SchemaRegistrySync $registrySync,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $operations
     * @return array{valid: bool, errors: list<string>, created_slugs: list<string>}
     */
    public function apply(array $operations, ConstrutorPage $page, User $user): array
    {
        if ($operations === []) {
            return [
                'valid' => true,
                'errors' => [],
                'created_slugs' => [],
            ];
        }

        $operations = $this->filterAlreadyExistingCreates($operations);

        if ($operations === []) {
            return [
                'valid' => true,
                'errors' => [],
                'created_slugs' => [],
            ];
        }

        $errors = $this->validator->validate($operations);

        if ($errors !== []) {
            return [
                'valid' => false,
                'errors' => $errors,
                'created_slugs' => [],
            ];
        }

        try {
            foreach ($operations as $sequence => $operation) {
                $filename = $this->compiler->migrationFilename($operation, $sequence);
                $content = $this->compiler->compileMigration($operation);
                $this->storage->writeMigration($filename, $content);
            }

            $this->migrationRunner->runPending();
        } catch (\Throwable $exception) {
            return [
                'valid' => false,
                'errors' => ['Migration extensão falhou: '.$exception->getMessage()],
                'created_slugs' => [],
            ];
        }

        $createdSlugs = [];

        try {
            DB::transaction(function () use ($operations, $page, $user, &$createdSlugs): void {
                foreach ($operations as $operation) {
                    $slug = (string) ($operation['slug'] ?? '');

                    if (($operation['action'] ?? null) === 'create_table') {
                        $definition = [
                            'slug' => $slug,
                            'label' => (string) ($operation['label'] ?? $slug),
                            'columns' => $operation['columns'] ?? [],
                        ];

                        ConstrutorSchemaTable::query()->create([
                            'slug' => $slug,
                            'table_name' => $this->validator->physicalTableName($slug),
                            'label' => (string) ($operation['label'] ?? $slug),
                            'definition' => $definition,
                            'revision' => 1,
                            'created_by_page_id' => $page->id,
                            'created_by' => $user->id,
                        ]);

                        $this->storage->writeModelArtifact(
                            Str::studly($slug).'.php',
                            $this->compiler->compileModelArtifact($slug, $definition),
                        );

                        $createdSlugs[] = $slug;
                    }

                    if (($operation['action'] ?? null) === 'alter_table') {
                        $registry = ConstrutorSchemaTable::query()->where('slug', $slug)->firstOrFail();
                        $definition = $registry->definition;
                        $definition['columns'] = array_merge(
                            $definition['columns'] ?? [],
                            $operation['add_columns'] ?? [],
                        );

                        $registry->update([
                            'definition' => $definition,
                            'revision' => $registry->revision + 1,
                        ]);

                        $this->storage->writeModelArtifact(
                            Str::studly($slug).'.php',
                            $this->compiler->compileModelArtifact($slug, $definition),
                        );

                        $createdSlugs[] = $slug;
                    }
                }

                $this->registrySync->sync();
            });
        } catch (\Throwable $exception) {
            return [
                'valid' => false,
                'errors' => ['Falha ao registrar schema: '.$exception->getMessage()],
                'created_slugs' => [],
            ];
        }

        return [
            'valid' => true,
            'errors' => [],
            'created_slugs' => array_values(array_unique($createdSlugs)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $operations
     * @return list<array<string, mixed>>
     */
    private function filterAlreadyExistingCreates(array $operations): array
    {
        if (! tenancy()->initialized) {
            return $operations;
        }

        try {
            $existingSlugs = ConstrutorSchemaTable::query()->pluck('slug')->all();
        } catch (\Throwable) {
            return $operations;
        }

        if ($existingSlugs === []) {
            return $operations;
        }

        return array_values(array_filter(
            $operations,
            fn (array $operation): bool => ($operation['action'] ?? null) !== 'create_table'
                || ! in_array((string) ($operation['slug'] ?? ''), $existingSlugs, true),
        ));
    }
}
