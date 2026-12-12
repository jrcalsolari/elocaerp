<?php

namespace App\Http\Controllers\Construtor;

use App\Http\Controllers\Controller;
use App\Models\ConstrutorPage;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ConstrutorPageController extends Controller
{
    public function show(string $slug): Response
    {
        $page = ConstrutorPage::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->with('files')
            ->firstOrFail();

        $user = Auth::user();
        abort_unless($user?->can('construtor.use'), 403);

        foreach ($page->required_permissions ?? [] as $permission) {
            abort_unless($user->can($permission), 403);
        }

        return Inertia::render('Construtor/Show', [
            'page' => [
                'id' => $page->id,
                'name' => $page->name,
                'menu_label' => $page->menu_label,
                'slug' => $page->slug,
                'description' => $page->description,
                'icon' => $page->icon,
                'schema' => $page->schema,
                'render_mode' => $page->render_mode?->value ?? 'schema',
                'files' => $this->publishedFiles($page),
                'published' => true,
            ],
        ]);
    }

    /**
     * Arquivos da versão publicada: edições feitas depois no estúdio só valem após publicar de novo.
     *
     * @return list<array{path: string, hash: string}>
     */
    private function publishedFiles(ConstrutorPage $page): array
    {
        $snapshot = $page->publishedVersion?->files_snapshot;

        if (is_array($snapshot) && $snapshot !== []) {
            return collect($snapshot)
                ->filter(fn ($file) => is_array($file) && isset($file['path']))
                ->map(fn (array $file) => ['path' => $file['path'], 'hash' => (string) ($file['hash'] ?? '')])
                ->values()
                ->all();
        }

        return $page->files()->get(['path', 'hash'])->map(fn ($file) => ['path' => $file->path, 'hash' => $file->hash])->all();
    }
}
