<?php

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalKind;
use App\Models\Branch;
use App\Models\FiscalDocument;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationNfeNormalizer;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function gedoreActivationXml(): string
{
    return file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
}

function ensureGedoreBranch(): void
{
    Branch::query()->firstOrCreate(
        ['document_digits' => '72708896008'],
        [
            'name' => 'Filial Itatinga teste',
            'document' => '72708896008',
            'active' => true,
            'is_main' => true,
        ],
    );
}

test('arquivo inválido não cria fiscal', function () {
    withTenant(function () {
        $countBefore = FiscalDocument::query()->count();
        $project = app(ActivationProjectService::class)->create(['name' => 'Projeto inválido'], auth()->id());
        $upload = UploadedFile::fake()->createWithContent('lixo.xml', '<foo>');
        $file = app(ActivationFilePipelineService::class)->receive($project, $upload);

        expect($file->state)->toBe(ActivationFileState::Error)
            ->and(FiscalDocument::query()->count())->toBe($countBefore);
    });
});

test('NF-e válida em staging gera propostas sem fiscal no ERP', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        ensureGedoreBranch();

        $beforeFiscalCount = FiscalDocument::query()->count();
        $project = app(ActivationProjectService::class)->create(['name' => 'Projeto Gedore'], auth()->id());
        $service = app(ActivationFilePipelineService::class);
        $upload = UploadedFile::fake()->createWithContent('gedore.xml', gedoreActivationXml());
        $file = $service->receive($project, $upload);

        expect($file->state)->toBe(ActivationFileState::Staged)
            ->and($file->fiscal_document_id)->toBeNull();

        expect(FiscalDocument::query()->count())->toBe($beforeFiscalCount);

        expect($project->proposals()->where('kind', ActivationProposalKind::Partner)->exists())->toBeTrue()
            ->and($project->proposals()->where('kind', ActivationProposalKind::Product)->count())->toBeGreaterThan(0)
            ->and($project->proposals()->where('kind', ActivationProposalKind::Branch)->exists())->toBeTrue();
    });
});

test('identidade fiscal pré-existente é reutilizada sem duplicar', function () {
    withTenant(function () {
        ensureGedoreBranch();
        $xml = gedoreActivationXml();
        $normalized = app(ActivationNfeNormalizer::class)->normalize($xml);
        $key = $normalized['document']['access_key'];

        FiscalDocument::query()->create([
            'type' => 'nf_purchase',
            'status' => 'imported',
            'access_key' => $key,
            'model' => '55',
            'number' => '999',
            'subtotal' => 100,
            'tax_total' => 0,
            'total' => 100,
            'gross_amount' => 100,
            'net_amount' => 100,
        ]);

        $countBefore = FiscalDocument::query()->count();
        $project = app(ActivationProjectService::class)->create(['name' => 'Reuso'], auth()->id());
        $upload = UploadedFile::fake()->createWithContent('gedore.xml', $xml);
        $file = app(ActivationFilePipelineService::class)->receive($project, $upload);

        expect(FiscalDocument::query()->count())->toBe($countBefore)
            ->and($file->link_mode?->value)->toBe('reused');
    });
});
