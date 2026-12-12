<?php

namespace App\Services\Construtor;

use App\Models\ConstrutorPage;
use App\Models\ConstrutorPageFile;
use App\Models\ConstrutorPageVersion;
use App\Models\User;
use Illuminate\Support\Str;

class ConstrutorVersionService
{
    public function save(ConstrutorPage $page, User $user, ?string $prompt = null, ?array $patch = null): ConstrutorPageVersion
    {
        $nextVersion = (int) $page->versions()->max('version') + 1;

        $filesSnapshot = $page->files()
            ->get(['path', 'content', 'hash'])
            ->map(fn ($file) => [
                'path' => $file->path,
                'content' => $file->content,
                'hash' => $file->hash,
            ])
            ->all();

        return ConstrutorPageVersion::query()->create([
            'page_id' => $page->id,
            'version' => $nextVersion,
            'schema' => $page->schema,
            'prompt' => $prompt,
            'patch' => $patch,
            'files_snapshot' => $filesSnapshot !== [] ? $filesSnapshot : null,
            'created_by' => $user->id,
        ]);
    }

    public function restore(ConstrutorPage $page, ConstrutorPageVersion $version, User $user): ConstrutorPage
    {
        $page->schema = $version->schema;
        $page->updated_by = $user->id;
        $page->save();

        if (is_array($version->files_snapshot) && $version->files_snapshot !== []) {
            $page->files()->delete();

            foreach ($version->files_snapshot as $file) {
                if (! is_array($file) || ! isset($file['path'], $file['content'])) {
                    continue;
                }

                ConstrutorPageFile::query()->create([
                    'page_id' => $page->id,
                    'path' => $file['path'],
                    'content' => $file['content'],
                    'hash' => $file['hash'] ?? ConstrutorPageFile::hashContent($file['content']),
                ]);
            }
        }

        $this->save($page, $user, 'Restauração da versão '.$version->version);

        return $page->fresh(['files']);
    }

    public function updateSlug(ConstrutorPage $page, string $name): void
    {
        if ($page->status->value !== 'published') {
            $page->slug = Str::slug($name).'-'.Str::lower(Str::random(4));
        }
    }
}
