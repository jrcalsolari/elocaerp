<?php

namespace App\Construtor\Codegen;

use App\Models\ConstrutorPage;
use App\Support\Runtime\LambdaRuntime;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class PageFileSyncService
{
    public function basePath(string $pageId): string
    {
        return resource_path('js/construtor-pages/'.$pageId);
    }

    public function sync(ConstrutorPage $page): void
    {
        if (! $this->canWriteIntoProject()) {
            return;
        }

        $files = $page->files()->get(['path', 'content']);

        if ($files->isEmpty()) {
            $this->remove($page->id);

            return;
        }

        $base = $this->basePath($page->id);
        File::ensureDirectoryExists($base);

        foreach ($files as $file) {
            $relative = $this->relativePath($page->id, $file->path);
            $target = $base.'/'.$relative;
            $this->writeFile($target, $file->content, $page->id);
        }
    }

    /**
     * @param  array<string, string>  $files
     */
    public function syncFiles(string $pageId, array $files): void
    {
        if (! $this->canWriteIntoProject()) {
            return;
        }

        if ($files === []) {
            $this->remove($pageId);

            return;
        }

        $base = $this->basePath($pageId);
        File::ensureDirectoryExists($base);

        foreach ($files as $path => $content) {
            $relative = $this->relativePath($pageId, $path);
            $target = $base.'/'.$relative;
            $this->writeFile($target, $content, $pageId);
        }
    }

    private function writeFile(string $target, string $content, string $pageId): void
    {
        try {
            File::ensureDirectoryExists(dirname($target));

            if (! File::put($target, $content)) {
                Log::warning('construtor.page_file_sync_put_failed', [
                    'page_id' => $pageId,
                    'target' => $target,
                ]);
            }
        } catch (\Throwable $exception) {
            Log::warning('construtor.page_file_sync_failed', [
                'page_id' => $pageId,
                'target' => $target,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function remove(string $pageId): void
    {
        if (! $this->canWriteIntoProject()) {
            return;
        }

        $base = $this->basePath($pageId);

        if (File::isDirectory($base)) {
            File::deleteDirectory($base);
        }
    }

    private function canWriteIntoProject(): bool
    {
        return ! LambdaRuntime::isLambda();
    }

    private function relativePath(string $pageId, string $path): string
    {
        $prefix = 'pages/'.$pageId.'/';

        $relative = str_starts_with($path, $prefix)
            ? substr($path, strlen($prefix))
            : basename($path);

        return $this->assertSafeRelativePath($relative);
    }

    /**
     * Garante que o caminho relativo não escapa do diretório da página (sem `..`/absoluto)
     * e usa uma extensão permitida — independe de qualquer checagem feita antes de chegar
     * aqui (CompileGate, por exemplo, só roda no fluxo de apply, não no preview/restore).
     */
    private function assertSafeRelativePath(string $relative): string
    {
        $relative = str_replace('\\', '/', $relative);

        if ($relative === '' || ! preg_match('#^[A-Za-z0-9_\-./]+\.(tsx|ts|jsx|json)$#', $relative)) {
            throw new \RuntimeException("Caminho de arquivo Construtor inválido: {$relative}");
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new \RuntimeException("Caminho de arquivo Construtor inválido: {$relative}");
            }
        }

        return $relative;
    }
}
