<?php

use App\Enums\ActivationFileState;
use App\Enums\ActivationFiscalReviewStatus;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Services\Activation\ActivationImplantationJourneyService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('jornada aponta histórico quando tributação concluída e comercial está pronto', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Histórico',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::Completed,
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::CommercialDocument,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'commercial:x',
            'payload' => [],
        ]);

        $journey = app(ActivationImplantationJourneyService::class)->forProject($project);

        expect($journey['current_step'])->toBe('propostas');
    });
});

test('coleta com envio aberto não libera o avanço para o diagnóstico', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Envio',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::Pending,
            'long_running_task' => [
                'type' => 'xml_upload',
                'complete' => false,
            ],
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'x.xml',
            'storage_path' => 'activation/test/x.xml',
            'sha256' => str_repeat('c', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Staged,
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('3', 44),
            'normalized' => ['document' => ['access_key' => str_repeat('3', 44), 'model' => '55']],
        ]);

        $journey = app(ActivationImplantationJourneyService::class)->forProject($project);

        expect($journey['current_step'])->toBe('collect')
            ->and($journey['nav']['can_go_next'])->toBeFalse()
            ->and($journey['nav']['next_blockers'])->toContain('O envio dos XML ainda não terminou.');
    });
});

test('jornada aponta diagnóstico após coleta quando aguardando cadastros', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Jornada',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::AwaitingCadastros,
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'x.xml',
            'storage_path' => 'activation/test/x.xml',
            'sha256' => str_repeat('a', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Staged,
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('1', 44),
            'normalized' => ['document' => ['access_key' => str_repeat('1', 44), 'model' => '55']],
        ]);

        $journey = app(ActivationImplantationJourneyService::class)->forProject($project);

        expect($journey['current_step'])->toBe('diagnostico');
    });
});

test('jornada em modo leitura após import commit', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'RO',
            'status' => 'collecting',
            'import_committed_at' => now(),
        ]);

        $project->refresh();

        expect($project->import_committed_at)->not->toBeNull();

        $journey = app(ActivationImplantationJourneyService::class)->forProject($project);

        expect($journey['read_only'])->toBeTrue()
            ->and($journey['current_step'])->toBe('resultado')
            ->and($journey['nav']['can_go_next'])->toBeFalse();
    });
});

test('bloqueio coleta para diagnóstico com erros pendentes', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Erros',
            'status' => 'collecting',
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'bad.xml',
            'storage_path' => 'activation/test/bad.xml',
            'sha256' => str_repeat('d', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Error,
            'error_message' => 'falha',
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('4', 44),
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'x.xml',
            'storage_path' => 'activation/test/x.xml',
            'sha256' => str_repeat('a', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Staged,
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('5', 44),
            'normalized' => ['document' => ['access_key' => str_repeat('5', 44), 'model' => '55']],
        ]);

        $journey = app(ActivationImplantationJourneyService::class)->forProject($project);

        expect($journey['nav']['can_go_next'])->toBeFalse()
            ->and($journey['nav']['next_blockers'])->not->toBeEmpty();
    });
});

test('bloqueio diagnóstico para propostas com revisão pendente ou falha', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Diag gate',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::Pending,
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'x.xml',
            'storage_path' => 'activation/test/x.xml',
            'sha256' => str_repeat('a', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Staged,
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('1', 44),
            'normalized' => ['document' => ['access_key' => str_repeat('1', 44), 'model' => '55']],
        ]);

        $journey = app(ActivationImplantationJourneyService::class)->forProject($project);
        expect($journey['current_step'])->toBe('collect')
            ->and($journey['nav']['can_go_next'])->toBeTrue()
            ->and($journey['nav']['next_blockers'])->toBeEmpty();

        $project->update(['fiscal_review_status' => ActivationFiscalReviewStatus::Failed]);
        $journeyFailed = app(ActivationImplantationJourneyService::class)->forProject($project->refresh());
        expect($journeyFailed['nav']['next_blockers'])->toContain('Diagnóstico fiscal falhou. Reprocesse na aba Diagnóstico.');
    });
});

test('diagnóstico agendado permanece na etapa de diagnóstico mesmo com propostas pendentes', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Diag agendado',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::Scheduled,
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'x.xml',
            'storage_path' => 'activation/test/x.xml',
            'sha256' => str_repeat('e', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Staged,
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('7', 44),
            'normalized' => ['document' => ['access_key' => str_repeat('7', 44), 'model' => '55']],
        ]);

        ActivationProposal::query()->create([
            'activation_project_id' => $project->id,
            'kind' => ActivationProposalKind::Product,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'match_status' => ActivationProposalMatchStatus::New,
            'natural_key' => 'product:x',
            'payload' => [],
        ]);

        $journey = app(ActivationImplantationJourneyService::class)->forProject($project);

        expect($journey['current_step'])->toBe('diagnostico')
            ->and($journey['nav']['can_go_next'])->toBeFalse();
    });
});

test('libera diagnóstico para propostas com revisão concluída', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        $project = ActivationProject::query()->create([
            'name' => 'Diag ok',
            'status' => 'collecting',
            'fiscal_review_status' => ActivationFiscalReviewStatus::Completed,
        ]);

        ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => 'x.xml',
            'storage_path' => 'activation/test/x.xml',
            'sha256' => str_repeat('b', 64),
            'byte_size' => 10,
            'state' => ActivationFileState::Staged,
            'detected_model' => '55',
            'identity_strategy' => 'nfe_access_key',
            'identity_value' => str_repeat('2', 44),
            'normalized' => ['document' => ['access_key' => str_repeat('2', 44), 'model' => '55']],
        ]);

        $journey = app(ActivationImplantationJourneyService::class)->forProject($project);

        expect($journey['nav']['next_blockers'])->not->toContain('Inicie ou aguarde o diagnóstico fiscal.')
            ->and($journey['nav']['next_blockers'])->not->toContain('Diagnóstico fiscal falhou. Reprocesse na aba Diagnóstico.');
    });
});
