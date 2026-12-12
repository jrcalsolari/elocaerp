<?php

use App\Jobs\Activation\ProcessActivationFileJob;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('upload de xml enfileira processamento', function () {
    withTenant(function () {
        Queue::fake();

        $project = app(ActivationProjectService::class)->create(['name' => 'Fila'], auth()->id());
        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));

        $this->post(
            route('platform.activation.files.store', $project),
            [
                'xml_files' => [
                    UploadedFile::fake()->createWithContent('a.xml', $xml),
                    UploadedFile::fake()->createWithContent('b.xml', $xml),
                ],
            ],
        )->assertRedirect();

        Queue::assertPushed(ProcessActivationFileJob::class, 2);
    });
});

test('lote intermediário de upload não exibe flash de sucesso', function () {
    withTenant(function () {
        Queue::fake();

        $project = app(ActivationProjectService::class)->create(['name' => 'Lotes'], auth()->id());
        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));

        $response = $this->post(
            route('platform.activation.files.store', $project),
            [
                'xml_files' => [
                    UploadedFile::fake()->createWithContent('a.xml', $xml),
                ],
                'upload_batch_index' => 1,
                'upload_batch_total' => 3,
                'upload_files_total' => 45,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionMissing('success');

        $project->refresh();

        expect($project->long_running_task['type'] ?? null)->toBe('xml_upload')
            ->and($project->long_running_task['complete'] ?? null)->toBeFalse();
    });
});

test('último lote de upload reporta total de arquivos no flash', function () {
    withTenant(function () {
        Queue::fake();

        $project = app(ActivationProjectService::class)->create(['name' => 'Lotes'], auth()->id());
        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));

        $response = $this->post(
            route('platform.activation.files.store', $project),
            [
                'xml_files' => [
                    UploadedFile::fake()->createWithContent('a.xml', $xml),
                ],
                'upload_batch_index' => 3,
                'upload_batch_total' => 3,
                'upload_files_total' => 45,
            ],
        );

        $response->assertRedirect();
        $response->assertSessionHas('success', '45 nota(s) importada(s) com sucesso.');
    });
});
