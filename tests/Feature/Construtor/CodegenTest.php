<?php

use App\Construtor\Codegen\CodegenStudioService;
use App\Construtor\Codegen\SecurityGate;
use App\Enums\ConstrutorRenderMode;
use App\Models\ConstrutorPage;
use App\Models\User;
use App\Services\Construtor\ConstrutorStudioService;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config(['construtor.default_render_mode' => 'codegen', 'ai.providers.openai.key' => null]);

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

it('creates codegen page by default when configured', function () {
    $page = app(ConstrutorStudioService::class)->createPage($this->admin, 'Codegen');

    expect($page->render_mode)->toBe(ConstrutorRenderMode::Codegen);
});

it('blocks insecure generated code', function () {
    $gate = app(SecurityGate::class);

    $result = $gate->validate([
        'pages/x/Page.tsx' => "fetch('https://evil.com/test');",
    ]);

    expect($result['valid'])->toBeFalse();
});

it('returns typed errors when codegen apply fails', function () {
    $page = ConstrutorPage::query()->create([
        'name' => 'Vazia',
        'slug' => 'vazia-test',
        'icon' => 'table',
        'schema' => ['name' => 'Vazia', 'layout' => ['type' => 'page', 'id' => 'page-root', 'components' => []]],
        'render_mode' => ConstrutorRenderMode::Codegen,
        'status' => 'draft',
        'created_by' => $this->admin->id,
        'updated_by' => $this->admin->id,
    ]);

    $service = app(CodegenStudioService::class);
    $result = $service->apply($page, $this->admin, 'algo impossível sem template xyz123', [
        'assistantMessage' => 'nada',
        'files' => null,
        'operations' => null,
    ]);

    expect($result['applied'])->toBeFalse()
        ->and($result['errors'])->not->toBeEmpty();
});
