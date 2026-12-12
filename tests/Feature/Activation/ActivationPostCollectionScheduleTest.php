<?php

use App\Enums\ActivationFileState;
use App\Enums\ActivationFiscalReviewStatus;
use App\Jobs\Activation\ActivationPostCollectionAnalysisJob;
use App\Jobs\Activation\ScheduleActivationFiscalAnalysisJob;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('fila vazia não inicia o diagnóstico sozinha', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        Queue::fake([ActivationPostCollectionAnalysisJob::class]);

        $project = ActivationProject::query()->create([
            'name' => 'Post collection',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::Pending,
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'ok.xml',
            'storage_path' => 'activation/test/ok.xml',
            'sha256' => str_repeat('e', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Staged,
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('6', 44),
            'normalized' => ['document' => ['access_key' => str_repeat('6', 44), 'model' => '55']],
        ]);

        (new ScheduleActivationFiscalAnalysisJob((string) tenant('id'), (string) $project->id))->handle();

        Queue::assertNothingPushed();

        $project->refresh();

        expect($project->fiscal_review_status)->toBe(ActivationFiscalReviewStatus::Pending);
    });
});
