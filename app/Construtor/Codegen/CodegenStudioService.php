<?php

namespace App\Construtor\Codegen;

use App\Construtor\Qa\PageQaRunner;
use App\Construtor\Schema\SchemaApplyService;
use App\Enums\ConstrutorRenderMode;
use App\Models\ConstrutorPage;
use App\Models\ConstrutorPageFile;
use App\Models\ConstrutorSchemaTable;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CodegenStudioService
{
    public function __construct(
        private readonly GeneratedCodeSanitizer $codeSanitizer,
        private readonly SchemaApplyService $schemaApplyService,
        private readonly SecurityGate $securityGate,
        private readonly CompileGate $compileGate,
        private readonly PageQaRunner $pageQaRunner,
        private readonly PageFileSyncService $pageFileSyncService,
    ) {}

    /**
     * @param  array<string, mixed>  $agentResult
     * @return array{valid: bool, files: array<string, string>, fileEntries: list<array{path: string, hash: string}>, errors: list<string>, applied: bool, message: string, schema: array<string, mixed>|null}
     */
    public function apply(
        ConstrutorPage $page,
        User $user,
        string $message,
        array $agentResult,
    ): array {
        $currentFiles = $this->filesMap($page);
        $checklist = ['preview_loads'];
        $files = array_merge($currentFiles, is_array($agentResult['files'] ?? null) ? $agentResult['files'] : []);

        $schemaOperations = is_array($agentResult['schemaOperations'] ?? null)
            ? $agentResult['schemaOperations']
            : [];

        if ($files === $currentFiles && $schemaOperations === []) {
            return $this->failure('Nenhum arquivo foi modificado.');
        }

        if ($files === $currentFiles && $schemaOperations !== []) {
            return $this->failure(
                'A IA preparou estruturas de dados, mas não entregou o código da tela (Page.tsx). Confirme novamente ou peça para montar a interface.',
                ['Entregue mode=patch com filesJson (Page.tsx completo) junto com schemaOperationsJson.'],
            );
        }

        $extSchemaError = $this->validateExtSchemaCoverage($files, $schemaOperations);

        if ($extSchemaError !== null) {
            return $this->failure($extSchemaError, [$extSchemaError]);
        }

        $pendingExtSlugs = $this->pendingExtSlugs($schemaOperations);

        if ($schemaOperations !== []) {
            $schemaResult = $this->schemaApplyService->apply($schemaOperations, $page, $user);

            if (! $schemaResult['valid']) {
                return $this->failure(
                    'Não foi possível criar a tabela de dados solicitada.',
                    $schemaResult['errors'],
                );
            }

            $pendingExtSlugs = array_values(array_unique(array_merge(
                $pendingExtSlugs,
                $schemaResult['created_slugs'],
            )));
        }

        if ($files === $currentFiles) {
            return $this->failure('Nenhum arquivo TSX foi modificado.');
        }

        $files = $this->codeSanitizer->sanitizeFiles($files);

        $gateResult = $this->validateGates($files, $page, $checklist, $pendingExtSlugs);

        if (! $gateResult['valid']) {
            return $this->failure(implode(' ', $gateResult['errors']), $gateResult['errors']);
        }

        $successMessage = $agentResult['assistantMessage'] ?? 'Alteração aplicada com sucesso.';

        $emptySchema = [
            'name' => $page->schema['name'] ?? $page->name,
            'description' => $page->schema['description'] ?? '',
            'layout' => [
                'type' => 'page',
                'id' => 'page-root',
                'components' => [],
            ],
        ];

        DB::transaction(function () use ($page, $files, $user, $emptySchema): void {
            $page->files()->delete();

            foreach ($files as $path => $content) {
                ConstrutorPageFile::query()->create([
                    'page_id' => $page->id,
                    'path' => $path,
                    'content' => $content,
                    'hash' => ConstrutorPageFile::hashContent($content),
                ]);
            }

            $page->schema = $emptySchema;
            $page->render_mode = ConstrutorRenderMode::Codegen;
            $page->updated_by = $user->id;
            $page->save();
        });

        // Relação em memória fica stale após delete+recreate — evita falso "sem arquivos".
        $page->unsetRelation('files');

        $this->pageFileSyncService->syncFiles($page->id, $files);

        activity()
            ->performedOn($page)
            ->causedBy($user)
            ->withProperties([
                'content_hash' => ConstrutorPageFile::hashContent($files[array_key_first($files)] ?? ''),
            ])
            ->log('construtor.codegen.applied');

        return [
            'valid' => true,
            'files' => $files,
            'fileEntries' => $this->fileEntries($files),
            'errors' => [],
            'applied' => true,
            'message' => $successMessage,
            'schema' => $emptySchema,
        ];
    }

    /**
     * @param  array<string, string>  $files
     * @param  list<string>  $checklist
     * @param  list<string>  $pendingExtSlugs
     * @return array{valid: bool, errors: list<string>}
     */
    private function validateGates(array $files, ConstrutorPage $page, array $checklist, array $pendingExtSlugs = []): array
    {
        $security = $this->securityGate->validate($files, $pendingExtSlugs);

        if (! $security['valid']) {
            return $security;
        }

        $compile = $this->compileGate->compile($files, $page->id);

        if (! $compile['valid']) {
            return $compile;
        }

        return $this->pageQaRunner->run($page, $checklist, $files);
    }

    /**
     * Sempre lê do banco — a relação Eloquent fica stale após delete+recreate no apply.
     *
     * @return array<string, string>
     */
    public function filesMap(ConstrutorPage $page): array
    {
        $map = [];

        foreach ($page->files()->get(['path', 'content']) as $file) {
            $map[$file->path] = $file->content;
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $files
     * @return list<array{path: string, hash: string}>
     */
    private function fileEntries(array $files): array
    {
        $entries = [];

        foreach ($files as $path => $content) {
            $entries[] = [
                'path' => $path,
                'hash' => ConstrutorPageFile::hashContent($content),
            ];
        }

        return $entries;
    }

    /**
     * @param  list<string>  $errors
     * @return array{valid: bool, files: array<string, string>, fileEntries: list<array{path: string, hash: string}>, errors: list<string>, applied: bool, message: string, schema: null}
     */
    private function failure(string $message, array $errors = []): array
    {
        return [
            'valid' => false,
            'files' => [],
            'fileEntries' => [],
            'errors' => $errors !== [] ? $errors : [$message],
            'applied' => false,
            'message' => $message,
            'schema' => null,
        ];
    }

    /**
     * @param  array<string, string>  $files
     * @param  list<array<string, mixed>>  $schemaOperations
     */
    private function validateExtSchemaCoverage(array $files, array $schemaOperations): ?string
    {
        $referenced = $this->referencedExtSlugs($files);
        $pending = $this->pendingExtSlugs($schemaOperations);
        $registered = [];

        if (tenancy()->initialized) {
            try {
                $registered = ConstrutorSchemaTable::query()->pluck('slug')->all();
            } catch (\Throwable) {
                $registered = [];
            }
        }

        $known = array_values(array_unique(array_merge($registered, $pending)));
        $missing = array_values(array_diff($referenced, $known));

        if ($missing !== []) {
            return 'A tela usa /api/v1/ext/'.implode(', /api/v1/ext/', $missing).' mas a IA não enviou schemaOperationsJson para criar essas tabelas.';
        }

        return null;
    }

    /**
     * @param  array<string, string>  $files
     * @return list<string>
     */
    private function referencedExtSlugs(array $files): array
    {
        $slugs = [];

        foreach ($files as $content) {
            if (preg_match_all('#/api/v1/ext/([a-z][a-z0-9_]*)#', $content, $matches) < 1) {
                continue;
            }

            foreach ($matches[1] as $slug) {
                $slugs[] = $slug;
            }
        }

        return array_values(array_unique($slugs));
    }

    /**
     * @param  list<array<string, mixed>>  $schemaOperations
     * @return list<string>
     */
    private function pendingExtSlugs(array $schemaOperations): array
    {
        return collect($schemaOperations)
            ->filter(fn (array $operation) => in_array($operation['action'] ?? null, ['create_table', 'alter_table'], true))
            ->pluck('slug')
            ->filter(fn ($slug) => is_string($slug) && $slug !== '')
            ->values()
            ->all();
    }
}
