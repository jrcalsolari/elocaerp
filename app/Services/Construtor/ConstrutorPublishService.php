<?php

namespace App\Services\Construtor;

use App\Construtor\Validation\PageSchemaPipeline;
use App\Enums\ConstrutorPageStatus;
use App\Models\ConstrutorPage;
use App\Models\User;
use Illuminate\Support\Str;

class ConstrutorPublishService
{
    public function __construct(
        private readonly PageSchemaPipeline $pipeline,
        private readonly ConstrutorVersionService $versionService,
        private readonly ConstrutorPreviewService $previewService,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function publish(ConstrutorPage $page, User $user, array $options): ConstrutorPage
    {
        $page->loadMissing('files');

        if ($page->isCodegen()) {
            $codegenValidation = $this->previewService->validateForPublish($page);

            if (! $codegenValidation['valid']) {
                throw new \InvalidArgumentException(implode(' ', $codegenValidation['errors']));
            }
        } else {
            $validation = $this->pipeline->validate(
                $page->schema,
                $user,
                $options['required_permissions'] ?? $page->required_permissions,
            );

            if (! $validation['valid']) {
                throw new \InvalidArgumentException(implode(' ', $validation['errors']));
            }
        }

        $page->name = $options['name'] ?? $page->name;
        $page->icon = $options['icon'] ?? $page->icon;
        $page->menu_section = $options['menu_section'] ?? $page->menu_section;
        $page->menu_label = $options['menu_label'] ?? $page->name;
        $page->required_permissions = $options['required_permissions'] ?? ['construtor.use'];
        $page->status = ConstrutorPageStatus::Published;
        $page->slug = Str::slug($options['slug'] ?? $page->name);
        $page->updated_by = $user->id;
        $page->save();

        $version = $this->versionService->save($page, $user, 'Publicação');
        $page->published_version_id = $version->id;
        $page->save();

        return $page->fresh();
    }

    public function unpublish(ConstrutorPage $page, User $user): ConstrutorPage
    {
        $page->status = ConstrutorPageStatus::Draft;
        $page->updated_by = $user->id;
        $page->save();

        return $page;
    }
}
