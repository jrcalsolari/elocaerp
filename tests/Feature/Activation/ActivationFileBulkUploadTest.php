<?php

use App\Models\ActivationFile;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('upload json persiste mais de 30 xmls em uma requisição', function () {
    withTenant(function () {
        Queue::fake();

        $project = app(ActivationProjectService::class)->create(['name' => 'Bulk'], auth()->id());
        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $uploads = [];

        for ($i = 0; $i < 55; $i++) {
            $uploads[] = UploadedFile::fake()->createWithContent("bulk-{$i}.xml", $xml);
        }

        $response = $this->post(
            route('platform.activation.files.store', $project),
            [
                'xml_files' => $uploads,
                'upload_batch_size' => 55,
            ],
            ['Accept' => 'application/json'],
        );

        $response->assertOk()->assertJson(['queued' => 55, 'upload_complete' => true]);
        expect(ActivationFile::query()->where('activation_project_id', $project->id)->count())->toBe(55);
    });
});
