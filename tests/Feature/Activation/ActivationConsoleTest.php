<?php

use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('console do ativador responde para usuário autorizado', function () {
    $response = $this->get('http://demo.localhost/platform/activation');

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Platform/Activation/Index')
            ->has('projects')
            ->has('permissions')
            ->has('advisor'));
});

test('projeto selecionado persiste na sessão sem query na url', function () {
    $target = app(ActivationProjectService::class)->create(
        ['name' => 'Projeto B'],
        auth()->id(),
    );

    $this->post('http://demo.localhost/inertia/workspace', [
        '_target_route' => 'platform.activation.index',
        'project' => $target->id,
    ])->assertOk();

    $this->get('http://demo.localhost/platform/activation')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('selectedProject.id', $target->id));

    expect(session('activation.selected_project_id'))->toBe($target->id);
});
