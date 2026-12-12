<?php

use App\Construtor\Qa\PageQaRunner;
use App\Enums\ConstrutorRenderMode;
use App\Models\ConstrutorPage;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config(['construtor.default_render_mode' => 'schema', 'ai.providers.openai.key' => null]);
    $this->admin = User::query()->where('email', 'admin@gestaohub.test')->first();

    if ($this->admin === null) {
        $this->admin = User::factory()->create([
            'name' => 'Admin Gestão Hub',
            'email' => 'admin@gestaohub.test',
        ]);
        $this->admin->assignRole('admin');
    }

    actingAsTenantUser($this->admin);
});

it('browser qa fails when confirm dialog missing', function () {
    $page = ConstrutorPage::query()->create([
        'name' => 'QA2',
        'slug' => 'qa2-'.Str::random(4),
        'icon' => 'table',
        'schema' => ['name' => 'QA2', 'layout' => ['type' => 'page', 'id' => 'page-root', 'components' => []]],
        'render_mode' => ConstrutorRenderMode::Codegen,
        'status' => 'draft',
        'created_by' => $this->admin->id,
        'updated_by' => $this->admin->id,
    ]);

    $result = app(PageQaRunner::class)->run($page, ['delete_confirm_dialog'], [
        'pages/'.$page->id.'/Page.tsx' => 'export default function Page() { return null; }',
    ]);

    expect($result['valid'])->toBeFalse();
});
