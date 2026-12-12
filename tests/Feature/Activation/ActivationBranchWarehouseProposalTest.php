<?php

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Models\Branch;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/ActivationNfePipelineTest.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('tenant sem filial do emitente gera propostas branch e warehouse em staging', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        Branch::query()->where('document_digits', '35260350355890000122')->delete();

        $project = app(ActivationProjectService::class)->create(['name' => 'Filial nova'], auth()->id());
        $service = app(ActivationFilePipelineService::class);
        $upload = UploadedFile::fake()->createWithContent('nfe.xml', gedoreActivationXml());
        $file = $service->receive($project, $upload);

        expect($file->state)->toBe(ActivationFileState::Staged);

        $branchProposal = $project->proposals()->where('kind', ActivationProposalKind::Branch)->first();
        expect($branchProposal)->not->toBeNull()
            ->and($branchProposal->match_status->value)->toBe('new');

        expect($project->proposals()->where('kind', ActivationProposalKind::Warehouse)->exists())->toBeTrue();
    });
});

test('filial existente autoaceita proposta branch', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        ensureGedoreBranch();

        $project = app(ActivationProjectService::class)->create(['name' => 'Filial ok'], auth()->id());
        $service = app(ActivationFilePipelineService::class);
        $upload = UploadedFile::fake()->createWithContent('nfe.xml', gedoreActivationXml());
        $service->receive($project, $upload);

        $branchProposal = $project->proposals()->where('kind', ActivationProposalKind::Branch)->first();

        expect($branchProposal->match_status->value)->toBe('existing')
            ->and($branchProposal->decision)->toBe(ActivationProposalDecision::Accepted);
    });
});
