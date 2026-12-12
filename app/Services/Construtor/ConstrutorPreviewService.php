<?php

namespace App\Services\Construtor;

use App\Construtor\Codegen\CompileGate;
use App\Construtor\Codegen\ConstrutorCompileClient;
use App\Construtor\Codegen\GeneratedCodeSanitizer;
use App\Construtor\Codegen\SecurityGate;
use App\Construtor\Qa\PageQaRunner;
use App\Models\ConstrutorPage;

class ConstrutorPreviewService
{
    public function __construct(
        private readonly SecurityGate $securityGate,
        private readonly CompileGate $compileGate,
        private readonly PageQaRunner $pageQaRunner,
        private readonly GeneratedCodeSanitizer $codeSanitizer,
        private readonly ConstrutorCompileClient $compiler,
    ) {}

    /**
     * Arquivos da versão publicada (o que os usuários veem no menu), ou null se não houver snapshot.
     *
     * @return array<string, string>|null
     */
    public function publishedFilesMap(ConstrutorPage $page): ?array
    {
        $snapshot = $page->status?->value === 'published' ? $page->publishedVersion?->files_snapshot : null;

        if (! is_array($snapshot) || $snapshot === []) {
            return null;
        }

        $map = [];

        foreach ($snapshot as $file) {
            if (is_array($file) && isset($file['path'], $file['content'])) {
                $map[$file['path']] = $this->sanitizePreviewSource($file['path'], $file['content']);
            }
        }

        return $map === [] ? null : $map;
    }

    /**
     * Sempre lê do banco — evita relação stale após apply delete+recreate.
     *
     * @return array<string, string>
     */
    public function filesMap(ConstrutorPage $page): array
    {
        $map = [];

        foreach ($page->files()->get(['path', 'content']) as $file) {
            $map[$file->path] = $this->sanitizePreviewSource($file->path, $file->content);
        }

        return $map;
    }

    /**
     * Validação leve para preview no Studio — security + compile apenas.
     *
     * @return array{valid: bool, errors: list<string>}
     */
    public function validateForPreview(ConstrutorPage $page): array
    {
        if (! $page->isCodegen()) {
            return ['valid' => true, 'errors' => []];
        }

        $files = $this->filesMap($page);

        if ($files === []) {
            return ['valid' => true, 'errors' => []];
        }

        $security = $this->securityGate->validate($files);

        if (! $security['valid']) {
            return $security;
        }

        return $this->compileGate->compile($files, $page->id);
    }

    /**
     * Validação completa para publicação.
     *
     * @return array{valid: bool, errors: list<string>}
     */
    public function validateForPublish(ConstrutorPage $page): array
    {
        if (! $page->isCodegen()) {
            return ['valid' => true, 'errors' => []];
        }

        $preview = $this->validateForPreview($page);

        if (! $preview['valid']) {
            return $preview;
        }

        $files = $this->filesMap($page);
        $checklist = $this->inferPublishChecklist($files, $page->schema ?? []);

        return $this->pageQaRunner->run($page, $checklist, $files);
    }

    /**
     * @param  array<string, string>  $files
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function inferPublishChecklist(array $files, array $schema): array
    {
        $entry = collect($files)->first(fn ($content, $path) => str_contains($path, 'Page.tsx'));

        if (is_string($entry) && str_contains($entry, 'KanbanBoard')) {
            return ['kanban_visible', 'preview_loads'];
        }

        if (is_string($entry) && str_contains($entry, 'useConfirm')) {
            return ['table_loads', 'edit_button', 'delete_confirm_dialog'];
        }

        if (($schema['layout']['components'] ?? []) !== []) {
            return ['table_loads'];
        }

        return ['preview_loads'];
    }

    /**
     * @return array{success: bool, bundle: ?string, errors: list<string>}
     */
    public function bundleForPreview(array $files): array
    {
        if ($files === []) {
            return ['success' => false, 'bundle' => null, 'errors' => ['Nenhum arquivo para compilar.']];
        }

        $prepared = [];

        foreach ($files as $path => $content) {
            $prepared[$path] = $this->sanitizePreviewSource($path, $content);
        }

        $entry = $this->resolveBundleEntry($prepared) ?? 'Page.tsx';
        $prepared['PreviewRoot.tsx'] = $this->previewRootSource($entry);

        return $this->compiler->bundle($prepared, 'PreviewRoot.tsx');
    }

    /**
     * @param  array<string, string>  $files
     */
    private function resolveBundleEntry(array $files): ?string
    {
        foreach (array_keys($files) as $path) {
            if (str_ends_with($path, 'Page.tsx') || str_ends_with($path, 'Page.jsx')) {
                return basename($path);
            }
        }

        return null;
    }

    private function previewRootSource(string $pageFile): string
    {
        return <<<TSX
import Page from './{$pageFile}';
import { ConfirmProvider } from '@/Components/ConfirmDialog';

export default function PreviewRoot() {
    return (
        <ConfirmProvider>
            <Page />
        </ConfirmProvider>
    );
}
TSX;
    }

    public function transpileToModule(ConstrutorPage $page): ?string
    {
        $result = $this->bundleForPreview($this->filesMap($page));

        return $result['success'] ? $result['bundle'] : null;
    }

    private function sanitizePreviewSource(string $path, string $content): string
    {
        if (! str_ends_with($path, '.tsx') && ! str_ends_with($path, '.ts') && ! str_ends_with($path, '.jsx') && ! str_ends_with($path, '.js')) {
            return $content;
        }

        return $this->codeSanitizer->sanitizeSource($content);
    }

    /**
     * @deprecated Mantido apenas por compatibilidade histórica.
     */
    private function stripTypes(string $content): string
    {
        return $content;
    }
}
