<?php

use App\Enums\ActivationFileState;
use App\Jobs\Activation\ProcessActivationFileJob;
use App\Models\ActivationFile;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('listagem de notas do ativador é paginada e não carrega normalized em massa', function () {
    $project = app(ActivationProjectService::class)->create(['name' => 'Paginação'], auth()->id());

    for ($i = 0; $i < 55; $i++) {
        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => "nota-{$i}.xml",
            'storage_path' => "activation/{$project->id}/nota-{$i}.xml",
            'sha256' => hash('sha256', (string) $i),
            'byte_size' => 100,
            'state' => ActivationFileState::Received,
            'normalized' => ['heavy' => str_repeat('x', 500)],
        ]);
    }

    $response = $this->post('http://demo.localhost/inertia/workspace', [
        '_target_route' => 'platform.activation.index',
        'project' => $project->id,
        'files_page' => 1,
        'files_per_page' => 20,
    ]);

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('files.data', 20)
            ->where('files.total', 55)
            ->where('files.current_page', 1)
            ->where('fileFilters.per_page', 20)
            ->where('selectedProject.files_count', 55)
            ->missing('files.data.0.normalized'));

    $pageTwo = $this->post('http://demo.localhost/inertia/workspace', [
        '_target_route' => 'platform.activation.index',
        'project' => $project->id,
        'files_page' => 2,
        'files_per_page' => 20,
    ]);

    $pageTwo->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('files.data', 20)
            ->where('files.current_page', 2)
            ->where('fileFilters.page', 2));
});

test('reprocessa em lote apenas arquivos em erro do projeto', function () {
    $project = app(ActivationProjectService::class)->create(['name' => 'Reprocessar'], auth()->id());

    $errorFile = ActivationFile::query()->create([
        'activation_project_id' => $project->id,
        'original_name' => 'erro.xml',
        'storage_path' => "activation/{$project->id}/erro.xml",
        'sha256' => hash('sha256', 'erro'),
        'byte_size' => 100,
        'state' => ActivationFileState::Error,
        'error_message' => 'Falha de teste',
    ]);

    ActivationFile::query()->create([
        'activation_project_id' => $project->id,
        'original_name' => 'ok.xml',
        'storage_path' => "activation/{$project->id}/ok.xml",
        'sha256' => hash('sha256', 'ok'),
        'byte_size' => 100,
        'state' => ActivationFileState::Effected,
    ]);

    Queue::fake();

    $response = $this->post('http://demo.localhost/platform/activation/projects/'.$project->id.'/files/reprocess-errors', [
        'files_state' => 'error',
    ]);

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('files_state=error');

    $errorFile->refresh();

    expect($errorFile->state)->toBe(ActivationFileState::Received)
        ->and($errorFile->error_message)->toBeNull();

    Queue::assertPushed(ProcessActivationFileJob::class, 1);
});

test('listagem de notas filtra por files_state error', function () {
    $project = app(ActivationProjectService::class)->create(['name' => 'Filtro erro'], auth()->id());

    ActivationFile::query()->create([
        'activation_project_id' => $project->id,
        'original_name' => 'erro.xml',
        'storage_path' => "activation/{$project->id}/erro.xml",
        'sha256' => hash('sha256', 'erro-filter'),
        'byte_size' => 100,
        'state' => ActivationFileState::Error,
        'error_message' => 'Falha',
    ]);

    ActivationFile::query()->create([
        'activation_project_id' => $project->id,
        'original_name' => 'ok.xml',
        'storage_path' => "activation/{$project->id}/ok.xml",
        'sha256' => hash('sha256', 'ok-filter'),
        'byte_size' => 100,
        'state' => ActivationFileState::Effected,
    ]);

    $response = $this->post('http://demo.localhost/inertia/workspace', [
        '_target_route' => 'platform.activation.index',
        'project' => $project->id,
        'files_state' => 'error',
        'files_page' => 1,
    ]);

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('files.data', 1)
            ->where('files.total', 1)
            ->where('fileFilters.state', 'error')
            ->where('files.data.0.state', 'error'));
});
