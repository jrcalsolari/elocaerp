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

test('upload aceita xml com mime application/octet-stream pela extensão', function () {
    withTenant(function () {
        Queue::fake();

        $project = app(ActivationProjectService::class)->create(['name' => 'Mime'], auth()->id());
        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));

        $response = $this->post(
            route('platform.activation.files.store', $project),
            [
                'xml_files' => [
                    UploadedFile::fake()->createWithContent('nota.xml', $xml, 'application/octet-stream'),
                ],
                'upload_batch_size' => 1,
            ],
            ['Accept' => 'application/json'],
        );

        $response->assertOk()->assertJson(['queued' => 1]);
        Queue::assertPushed(ProcessActivationFileJob::class, 1);
    });
});
