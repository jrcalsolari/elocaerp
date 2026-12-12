<?php

namespace Database\Seeders\Demo;

use App\Construtor\Codegen\CodegenStudioService;
use App\Enums\ConstrutorPageStatus;
use App\Enums\ConstrutorRenderMode;
use App\Models\ConstrutorPage;
use App\Models\User;
use App\Services\Construtor\ConstrutorPublishService;
use Illuminate\Database\Seeder;

/**
 * Página publicada fixa no tenant demo (Onda 0 — onboarding Construtor / charter T83).
 */
class DemoConstrutorPublishedPageSeeder extends Seeder
{
    public const SLUG = 'dashboard-os-e-campo';

    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@gestaohub.test')->first();

        if (! $admin) {
            return;
        }

        $page = ConstrutorPage::query()->where('slug', self::SLUG)->first();

        if ($page && $this->publishedPageIsCurrent($page)) {
            return;
        }

        if (! $page) {
            $page = ConstrutorPage::query()->create([
                'name' => 'Dashboard O.S. e Campo',
                'slug' => self::SLUG,
                'icon' => 'chart-line',
                'schema' => [
                    'name' => 'Dashboard O.S. e Campo',
                    'layout' => ['type' => 'page', 'id' => 'page-root', 'components' => []],
                ],
                'render_mode' => ConstrutorRenderMode::Codegen,
                'status' => ConstrutorPageStatus::Draft,
                'created_by' => $admin->id,
                'updated_by' => $admin->id,
            ]);
        }

        $result = app(CodegenStudioService::class)->apply(
            $page->fresh(),
            $admin,
            'Dashboard O.S. e Campo (demo)',
            [
                'assistantMessage' => 'Tela demo provisionada.',
                'files' => ['pages/'.$page->id.'/Page.tsx' => (string) file_get_contents(__DIR__.'/stubs/DashboardOsECampo.tsx')],
            ],
        );

        if (! ($result['applied'] ?? false)) {
            if (app()->environment('testing')) {
                return;
            }

            throw new \RuntimeException(
                'Não foi possível gerar a página demo do Construtor: '.($result['message'] ?? 'erro desconhecido'),
            );
        }

        app(ConstrutorPublishService::class)->publish($page->fresh(), $admin, [
            'name' => 'Dashboard O.S. e Campo',
            'slug' => self::SLUG,
            'icon' => 'chart-line',
            'menu_section' => 'Relatórios',
            'menu_label' => 'O.S. e Campo',
            'required_permissions' => ['construtor.use'],
        ]);
    }

    private function publishedPageIsCurrent(ConstrutorPage $page): bool
    {
        if ($page->status !== ConstrutorPageStatus::Published || ! $page->files()->exists()) {
            return false;
        }

        $content = $page->files()->first()?->content ?? '';

        return str_contains($content, 'loadAllPages');
    }
}
