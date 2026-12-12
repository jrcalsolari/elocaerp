<?php

namespace App\Construtor\Schema;

use Illuminate\Support\Facades\File;

class SchemaArtifactsStorage
{
    public function basePath(): string
    {
        return storage_path('app/'.trim((string) config('construtor.schema_store.artifacts_path', 'construtor-schema'), '/'));
    }

    public function migrationsPath(): string
    {
        return $this->basePath().'/migrations';
    }

    public function modelsPath(): string
    {
        return $this->basePath().'/models';
    }

    public function schemaJsonPath(): string
    {
        return $this->basePath().'/schema.json';
    }

    public function ensureDirectories(): void
    {
        File::ensureDirectoryExists($this->migrationsPath());
        File::ensureDirectoryExists($this->modelsPath());
    }

    /**
     * @return array<string, mixed>
     */
    public function readSchemaJson(): array
    {
        $path = $this->schemaJsonPath();

        if (! File::exists($path)) {
            return ['tables' => []];
        }

        try {
            $decoded = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['tables' => []];
        }

        return is_array($decoded) ? $decoded : ['tables' => []];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function writeSchemaJson(array $payload): void
    {
        $this->ensureDirectories();
        File::put(
            $this->schemaJsonPath(),
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n",
        );
    }

    public function writeMigration(string $filename, string $content): string
    {
        $this->ensureDirectories();
        $path = $this->migrationsPath().'/'.ltrim($filename, '/');
        File::put($path, $content);

        return $path;
    }

    public function writeModelArtifact(string $filename, string $content): string
    {
        $this->ensureDirectories();
        $path = $this->modelsPath().'/'.ltrim($filename, '/');
        File::put($path, $content);

        return $path;
    }

    /**
     * @return list<string>
     */
    public function migrationFiles(): array
    {
        $path = $this->migrationsPath();

        if (! File::isDirectory($path)) {
            return [];
        }

        return collect(File::files($path))
            ->map(fn (\SplFileInfo $file) => $file->getPathname())
            ->sort()
            ->values()
            ->all();
    }
}
