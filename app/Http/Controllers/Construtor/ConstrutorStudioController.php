<?php

namespace App\Http\Controllers\Construtor;

use App\Construtor\Chat\PlanCopy;
use App\Construtor\Codegen\PageFileSyncService;
use App\Construtor\Runtime\AgentRun;
use App\Construtor\Runtime\PreviewErrorStore;
use App\Construtor\Schema\SchemaPageCleanupService;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Construtor\Concerns\ManagesConstrutorConnections;
use App\Http\Controllers\Controller;
use App\Http\Requests\Construtor\StoreConstrutorPageRequest;
use App\Models\ConstrutorPage;
use App\Services\Construtor\ConstrutorAgentRunner;
use App\Services\Construtor\ConstrutorPreviewService;
use App\Services\Construtor\ConstrutorPublishService;
use App\Services\Construtor\ConstrutorReferenceImageAnalyzer;
use App\Services\Construtor\ConstrutorStudioService;
use App\Services\Construtor\ConstrutorVersionService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Storage\UserFileStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConstrutorStudioController extends Controller
{
    use ExportsCatalogList, ManagesConstrutorConnections;
    use ResolvesListModalProps;

    public function index(Request $request): Response
    {
        $this->authorizeConstrutor();

        $query = ConstrutorPage::query()
            ->where(function ($query) {
                $query->where('created_by', Auth::id())
                    ->orWhere('status', 'published');
            });

        if ($search = trim($request->string('search')->toString())) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('menu_label', 'like', "%{$search}%")
                    ->orWhere('menu_section', 'like', "%{$search}%");
            });
        }

        $pages = ListQuery::paginate(
            $query,
            $request,
            ['name', 'status', 'menu_section', 'menu_label', 'updated_at', 'created_at'],
            'updated_at',
            'desc',
        );

        return Inertia::render('Construtor/Index', [
            'pages' => $pages,
            'filters' => ListQuery::filters($request, [
                'search' => $request->input('search'),
            ]),
            'suggestions' => config('construtor.suggestions', []),
            'canManageConnections' => Auth::user()?->can('construtor.connections.manage') ?? false,
            ...$this->connectionsContext($request),
            'exportConfig' => CatalogListExportPresenter::config('construtor-pages'),
            'modalProps' => $this->resolveConstrutorModalProps($request),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveConstrutorModalProps(Request $request): ?array
    {
        return match ($request->input('_modal')) {
            'create' => ['record' => null],
            'connections' => ['record' => null],
            'studio' => $this->resolveEditModalProps(
                $request,
                ConstrutorPage::class,
                fn (ConstrutorPage $page) => $this->authorizedStudioProps($page),
            ),
            default => null,
        };
    }

    public function create(StoreConstrutorPageRequest $request, ConstrutorStudioService $studio): RedirectResponse
    {
        $page = $studio->createPage(Auth::user(), $request->validated('name'));

        return redirect()
            ->route('construtor.index')
            ->with('workspace_modal', [
                'type' => 'studio',
                'recordId' => $page->id,
                'data' => [],
            ])
            ->with('success', 'Tela criada. Descreva o que você precisa no chat.');
    }

    public function show(ConstrutorPage $page): Response
    {
        return Inertia::render('Construtor/Studio', $this->authorizedStudioProps($page));
    }

    /**
     * @return array<string, mixed>
     */
    protected function authorizedStudioProps(ConstrutorPage $page): array
    {
        $this->authorizePageAccess($page);

        return $this->studioProps($page);
    }

    /**
     * @return array<string, mixed>
     */
    protected function studioProps(ConstrutorPage $page): array
    {
        $pageFileSync = app(PageFileSyncService::class);

        $page->load(['conversation.messages', 'files', 'versions' => fn ($q) => $q->latest('version')->limit(20)]);
        $pageFileSync->sync($page);

        return [
            'page' => [
                'id' => $page->id,
                'name' => $page->name,
                'slug' => $page->slug,
                'description' => $page->description,
                'icon' => $page->icon,
                'schema' => $page->schema,
                'render_mode' => $page->render_mode?->value ?? 'schema',
                'files' => $page->files->map(fn ($file) => [
                    'path' => $file->path,
                    'hash' => $file->hash,
                ]),
                'status' => $page->status->value,
                'published_signature' => $page->status->value === 'published'
                    ? collect($page->publishedVersion?->files_snapshot ?? [])
                        ->map(fn ($file) => ($file['path'] ?? '').':'.($file['hash'] ?? ''))
                        ->sort()
                        ->implode('|')
                    : null,
                'menu_section' => $page->menu_section,
                'menu_label' => $page->menu_label,
                'required_permissions' => $page->required_permissions,
            ],
            'messages' => ($page->conversation?->messages()->orderBy('created_at')->get() ?? collect())
                ->map(function ($message) {
                    $payload = $message->toArray();

                    if ($message->role !== 'assistant' || isset($message->metadata['run_id'])) {
                        return $payload;
                    }

                    $presented = PlanCopy::presentAssistant(
                        (string) $message->content,
                        $message->metadata ?? [],
                    );

                    $payload['content'] = $presented['content'];
                    $payload['metadata'] = $presented['metadata'];

                    return $payload;
                })
                ->values(),
            'versions' => $this->versionList($page),
            'suggestions' => config('construtor.suggestions', []),
            'menuSections' => config('construtor.menu_sections', []),
        ];
    }

    public function chat(
        Request $request,
        ConstrutorPage $page,
        ConstrutorStudioService $studio,
        ConstrutorReferenceImageAnalyzer $imageAnalyzer,
    ): JsonResponse {
        $this->authorizePageAccess($page);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'reference_image' => ['nullable', 'image', 'max:8192'],
            'action' => ['nullable', 'string', 'in:build'],
            'selected_element' => ['nullable', 'array'],
            'selected_element.file' => ['nullable', 'string', 'max:255'],
            'selected_element.line' => ['nullable', 'integer'],
            'selected_element.tag' => ['nullable', 'string', 'max:60'],
            'selected_element.component' => ['nullable', 'string', 'max:80'],
            'selected_element.text' => ['nullable', 'string', 'max:300'],
            'selected_element.section' => ['nullable', 'string', 'max:160'],
        ]);

        $referenceImage = null;

        if ($request->hasFile('reference_image')) {
            $upload = $request->file('reference_image');
            $path = $upload->store(
                'construtor-reference-images',
                UserFileStorage::name(),
            );
            $referenceImage = [
                'url' => tenancy()->initialized
                    ? url('/tenancy/assets/'.$path)
                    : UserFileStorage::disk()->url($path),
                'path' => $path,
                'analysis' => $imageAnalyzer->analyze($upload),
            ];
        }

        try {
            $result = $studio->processMessage($page, Auth::user(), $validated['message'], $referenceImage, [
                'action' => $validated['action'] ?? null,
                'selected_element' => $validated['selected_element'] ?? null,
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            $result = [
                'assistantMessage' => 'Não consegui processar seu pedido agora. Tente novamente em instantes.',
                'applied' => false,
                'schema' => $page->schema,
                'errors' => [$exception->getMessage()],
            ];
        }

        if (($result['busy'] ?? false) === true) {
            return response()->json(['assistantMessage' => $result['assistantMessage']], 409);
        }

        if (($result['queued'] ?? false) === true) {
            return response()->json(['queued' => true, 'run_id' => $result['run_id']], 202);
        }

        if (isset($result['run_id'])) {
            return response()->json($this->agentResultPayload($page, $result));
        }

        $presented = PlanCopy::presentAssistant(
            (string) ($result['assistantMessage'] ?? ''),
            [
                'planMarkdown' => $result['planMarkdown'] ?? null,
                'mode' => $result['mode'] ?? null,
                'awaitingConfirmation' => $result['awaitingConfirmation'] ?? false,
                'planPreviewImageUrl' => $result['planPreviewImageUrl'] ?? null,
            ],
        );

        return response()->json([
            'assistantMessage' => $presented['content'],
            'schema' => $result['schema'] ?? $page->fresh()->schema,
            'files' => $result['fileEntries'] ?? $page->fresh()->files->map(fn ($file) => [
                'path' => $file->path,
                'hash' => $file->hash,
            ])->values(),
            'fileEntries' => $result['fileEntries'] ?? $page->fresh()->files->map(fn ($file) => [
                'path' => $file->path,
                'hash' => $file->hash,
            ])->values(),
            'applied' => $result['applied'] ?? false,
            'errors' => $result['errors'] ?? [],
            'planMarkdown' => $presented['metadata']['planMarkdown'] ?? null,
            'planPreviewImageUrl' => $presented['metadata']['planPreviewImageUrl'] ?? null,
            'mode' => $result['mode'] ?? null,
            'awaitingConfirmation' => (bool) ($result['awaitingConfirmation'] ?? false),
            'render_mode' => $result['render_mode'] ?? $page->fresh()->render_mode?->value,
        ]);
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function agentResultPayload(ConstrutorPage $page, array $result): array
    {
        $fresh = $page->fresh('files');
        $fileEntries = $result['fileEntries'] ?? $fresh->files->map(fn ($file) => ['path' => $file->path, 'hash' => $file->hash])->values()->all();

        return [
            'message_id' => $result['message_id'] ?? null,
            'run_id' => $result['run_id'],
            'assistantMessage' => (string) ($result['assistantMessage'] ?? ''),
            'applied' => (bool) ($result['applied'] ?? false),
            'mode' => $result['mode'] ?? null,
            'awaitingConfirmation' => (bool) ($result['awaitingConfirmation'] ?? false),
            'plan' => $result['plan'] ?? null,
            'errors' => $result['errors'] ?? [],
            'warnings' => $result['warnings'] ?? [],
            'diff' => $result['diff'] ?? [],
            'suggestions' => $result['suggestions'] ?? [],
            'steps' => $result['steps'] ?? [],
            'version_id' => $result['version_id'] ?? null,
            'schema' => $fresh->schema,
            'files' => $fileEntries,
            'fileEntries' => $fileEntries,
            'render_mode' => $fresh->render_mode?->value,
            'versions' => $this->versionList($fresh),
        ];
    }

    /**
     * @return list<array{id: string, version: int, prompt: string|null, created_at: string|null}>
     */
    private function versionList(ConstrutorPage $page): array
    {
        return $page->versions()->latest('version')->limit(30)->get(['id', 'version', 'prompt', 'created_at', 'files_snapshot'])
            ->map(fn ($version) => [
                'id' => $version->id,
                'version' => (int) $version->version,
                'prompt' => $version->prompt,
                'created_at' => $version->created_at?->toIso8601String(),
                'files_hash' => md5(collect(is_array($version->files_snapshot) ? $version->files_snapshot : [])
                    ->map(fn ($file) => ($file['path'] ?? '').':'.($file['hash'] ?? md5((string) ($file['content'] ?? ''))))
                    ->sort()
                    ->implode('|')),
            ])->values()->all();
    }

    /**
     * Resposta de um turno do agente (fallback quando o broadcast não chega ao estúdio).
     */
    public function runStatus(ConstrutorPage $page, string $run): JsonResponse
    {
        $this->authorizePageAccess($page);

        $message = $page->conversation?->messages()
            ->where('role', 'assistant')
            ->where('metadata->run_id', $run)
            ->latest('created_at')
            ->first();

        return response()->json([
            'done' => $message !== null,
            'busy' => ConstrutorAgentRunner::busy($page->id),
            'message' => $message?->toArray(),
        ]);
    }

    public function cancel(Request $request, ConstrutorPage $page): JsonResponse
    {
        $this->authorizePageAccess($page);
        $validated = $request->validate(['run_id' => ['required', 'string', 'max:64']]);
        AgentRun::requestCancel($page->id, $validated['run_id']);

        return response()->json(['ok' => true]);
    }

    public function previewErrors(Request $request, ConstrutorPage $page): JsonResponse
    {
        $this->authorizePageAccess($page);
        $validated = $request->validate([
            'kind' => ['nullable', 'string', 'in:runtime,compile,api,console,async,interaction'],
            'message' => ['required', 'string', 'max:2000'],
            'detail' => ['nullable', 'string', 'max:5000'],
        ]);
        PreviewErrorStore::push($page->id, $validated);

        return response()->json(['ok' => true]);
    }

    public function versions(ConstrutorPage $page): JsonResponse
    {
        $this->authorizePageAccess($page);

        return response()->json(['versions' => $this->versionList($page)]);
    }

    public function versionFiles(ConstrutorPage $page, string $version): JsonResponse
    {
        $this->authorizePageAccess($page);
        $entry = $page->versions()->findOrFail($version);
        $previous = $page->versions()->where('version', '<', $entry->version)->orderByDesc('version')->first();
        $strip = fn (string $path) => str_replace('pages/'.$page->id.'/', '', $path);
        $map = fn ($snapshot) => collect(is_array($snapshot) ? $snapshot : [])
            ->filter(fn ($file) => is_array($file) && isset($file['path'], $file['content']))
            ->mapWithKeys(fn (array $file) => [$strip($file['path']) => $file['content']])
            ->all();

        return response()->json([
            'version' => $entry->version,
            'prompt' => $entry->prompt,
            'created_at' => $entry->created_at?->toIso8601String(),
            'files' => $map($entry->files_snapshot),
            'previous_files' => $map($previous?->files_snapshot),
        ]);
    }

    public function previewModule(Request $request, ConstrutorPage $page, ConstrutorPreviewService $previewService, PageFileSyncService $pageFileSync): \Illuminate\Http\Response
    {
        $this->authorizePageAccess($page);

        $page->loadMissing('files');
        $pageFileSync->sync($page);

        $files = $request->boolean('published') ? $previewService->publishedFilesMap($page) : null;
        $bundleResult = $previewService->bundleForPreview($files ?? $previewService->filesMap($page));

        if (! $bundleResult['success'] || ($bundleResult['bundle'] ?? '') === '') {
            return response()->json([
                'message' => 'Não foi possível compilar o preview desta tela.',
                'errors' => $bundleResult['errors'],
            ], 422);
        }

        return response($bundleResult['bundle'], 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function previewStatus(ConstrutorPage $page, ConstrutorPreviewService $previewService, PageFileSyncService $pageFileSync): JsonResponse
    {
        $this->authorizePageAccess($page);

        $page->loadMissing('files');
        $pageFileSync->sync($page);
        $validation = $previewService->validateForPreview($page);

        return response()->json([
            'valid' => $validation['valid'],
            'errors' => $validation['errors'],
            'fileCount' => $page->files->count(),
            'synced' => true,
        ]);
    }

    public function save(Request $request, ConstrutorPage $page, ConstrutorVersionService $versions): RedirectResponse
    {
        $this->authorizePageAccess($page);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $schema = is_array($page->schema) ? $page->schema : [];
        $schema['name'] = $validated['name'];

        $page->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'schema' => $schema,
            'updated_by' => Auth::id(),
        ]);

        $versions->save($page, Auth::user(), $request->input('prompt'));

        return back()->with('success', 'Tela salva.');
    }

    public function publish(Request $request, ConstrutorPage $page, ConstrutorPublishService $publishService): RedirectResponse
    {
        $this->authorizePageManage();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['nullable', 'string', 'max:64'],
            'menu_section' => ['nullable', 'string', 'max:80'],
            'menu_label' => ['nullable', 'string', 'max:120'],
            'required_permissions' => ['nullable', 'array'],
            'required_permissions.*' => ['string'],
        ]);

        try {
            $publishService->publish($page, Auth::user(), $validated);
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['publish' => $exception->getMessage()]);
        }

        return back()->with('success', 'Tela publicada.');
    }

    public function restore(Request $request, ConstrutorPage $page, ConstrutorVersionService $versions, PageFileSyncService $fileSync): RedirectResponse|JsonResponse
    {
        $this->authorizePageAccess($page);

        if (ConstrutorAgentRunner::busy($page->id)) {
            abort(409, 'O agente está alterando esta tela. Aguarde terminar para restaurar uma versão.');
        }

        $validated = $request->validate([
            'version_id' => ['required', 'uuid', 'exists:construtor_page_versions,id'],
        ]);

        $version = $page->versions()->findOrFail($validated['version_id']);
        $restored = $versions->restore($page, $version, Auth::user());

        if ($restored->isCodegen()) {
            $fileSync->syncFiles($restored->id, $restored->files->pluck('content', 'path')->all());
            PreviewErrorStore::clear($restored->id);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'files' => $restored->files->map(fn ($file) => ['path' => $file->path, 'hash' => $file->hash])->values(),
                'schema' => $restored->schema,
                'render_mode' => $restored->render_mode?->value,
                'versions' => $this->versionList($restored),
            ]);
        }

        return back()->with('success', 'Versão restaurada.');
    }

    public function destroy(ConstrutorPage $page, SchemaPageCleanupService $schemaCleanup): RedirectResponse
    {
        $this->authorizePageDelete($page);

        $schemaCleanup->purgeForPage($page->id);
        $page->delete();

        return redirect()
            ->route('construtor.index')
            ->with('success', 'Tela excluída com sucesso.');
    }

    private function authorizeConstrutor(): void
    {
        abort_unless(Auth::user()?->can('construtor.use'), 403);
    }

    private function authorizePageManage(): void
    {
        abort_unless(Auth::user()?->can('construtor.pages.manage'), 403);
    }

    private function authorizePageAccess(ConstrutorPage $page): void
    {
        $user = Auth::user();
        abort_unless($user?->can('construtor.use'), 403);

        if ($page->status->value === 'draft' && $page->created_by !== $user->id && ! $user->can('construtor.pages.manage')) {
            abort(403);
        }
    }

    private function authorizePageDelete(ConstrutorPage $page): void
    {
        $user = Auth::user();
        abort_unless($user?->can('construtor.use'), 403);

        if ($page->created_by !== $user->id && ! $user->can('construtor.pages.manage')) {
            abort(403);
        }
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'construtor-pages');
    }
}
