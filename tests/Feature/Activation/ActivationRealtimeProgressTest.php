<?php

use App\Enums\ActivationFileState;
use App\Events\Realtime\ActivationProjectProgressUpdated;
use App\Models\Branch;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('processamento de arquivo dispara evento de progresso realtime', function () {
    withTenant(function () {
        Event::fake([ActivationProjectProgressUpdated::class]);

        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'Realtime'], auth()->id());

        config(['broadcasting.default' => 'log']);

        $file = app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('gedore.xml', $xml),
            processSynchronously: true,
        );

        expect($file->state)->toBe(ActivationFileState::Effected);

        Event::assertDispatched(ActivationProjectProgressUpdated::class, function (ActivationProjectProgressUpdated $event) use ($project) {
            return $event->activationProjectId === (string) $project->id
                && ($event->payload['files_total'] ?? 0) >= 1
                && isset($event->payload['files_by_state']);
        });
    });
});

test('evento de progresso usa canal por projeto', function () {
    $event = new ActivationProjectProgressUpdated('demo', 'project-uuid', [
        'activation_project_id' => 'project-uuid',
        'reason' => 'file_processed',
    ]);

    expect($event->broadcastAs())->toBe('activation.project.progress')
        ->and($event->broadcastOn()[0]->name)->toBe('private-tenant.demo.activation.project-uuid');
});
