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

test('upload sequencial com um xml por requisição persiste todos', function () {
    withTenant(function () {
        Queue::fake();

        $project = app(ActivationProjectService::class)->create(['name' => 'Seq'], auth()->id());
        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $total = 60;

        for ($i = 0; $i < $total; $i++) {
            $response = $this->post(
                route('platform.activation.files.store', $project),
                [
                    'xml' => UploadedFile::fake()->createWithContent("seq-{$i}.xml", $xml),
                    'upload_batch_index' => $i + 1,
                    'upload_batch_total' => $total,
                    'upload_files_total' => $total,
                ],
                ['Accept' => 'application/json'],
            );

            $response->assertOk()->assertJson(['queued' => 1]);
        }

        expect(ActivationFile::query()->where('activation_project_id', $project->id)->count())->toBe($total);
    });
});
