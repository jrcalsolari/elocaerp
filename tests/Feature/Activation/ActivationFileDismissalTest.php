<?php

use App\Enums\ActivationFileState;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Services\Activation\ActivationFileDismissalService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('ignorar arquivo com erro marca skipped e reduz bloqueio da jornada', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Dismiss',
            'status' => 'collecting',
        ]);

        $file = ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'bad.xml',
            'storage_path' => 'activation/test/bad.xml',
            'sha256' => str_repeat('b', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Error,
            'error_message' => 'XML inválido',
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('2', 44),
        ]);

        app(ActivationFileDismissalService::class)->dismiss($file);

        $file->refresh();

        expect($file->state)->toBe(ActivationFileState::Skipped)
            ->and($file->classification['user_dismissed'] ?? false)->toBeTrue()
            ->and(app(ActivationFileDismissalService::class)->pendingErrorCount((string) $project->id))->toBe(0);
    });
});

test('rota dismiss requer projeto mutável', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Readonly',
            'status' => 'collecting',
            'import_committed_at' => now(),
        ]);

        $file = ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'bad.xml',
            'storage_path' => 'activation/test/bad2.xml',
            'sha256' => str_repeat('c', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Error,
            'error_message' => 'XML inválido',
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('3', 44),
        ]);

        $response = $this->post(route('platform.activation.files.dismiss', $file));

        $response->assertForbidden();
    });
});

test('dismiss em lote zera erros e libera avanço da jornada', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Bulk dismiss',
            'status' => 'collecting',
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'bad1.xml',
            'storage_path' => 'activation/test/bad1.xml',
            'sha256' => str_repeat('d', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Error,
            'error_message' => 'XML inválido',
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('4', 44),
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'bad2.xml',
            'storage_path' => 'activation/test/bad2.xml',
            'sha256' => str_repeat('e', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Error,
            'error_message' => 'XML inválido',
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('5', 44),
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'ok.xml',
            'storage_path' => 'activation/test/ok.xml',
            'sha256' => str_repeat('f', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Staged,
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('6', 44),
            'normalized' => ['document' => ['access_key' => str_repeat('6', 44), 'model' => '55']],
        ]);

        $response = $this->post(route('platform.activation.files.dismiss-errors', $project));
        $response->assertRedirect();

        expect(app(ActivationFileDismissalService::class)->dismissAllErrors($project))->toBe(0)
            ->and(app(ActivationFileDismissalService::class)->pendingErrorCount((string) $project->id))->toBe(0)
            ->and(ActivationFile::query()->where('activation_project_id', $project->id)->where('state', ActivationFileState::Skipped)->count())->toBe(2);
    });
});
