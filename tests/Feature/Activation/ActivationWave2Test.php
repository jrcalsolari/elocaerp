<?php

use App\Enums\ActivationFileState;
use App\Enums\ActivationProposalKind;
use App\Models\ActivationProject;
use App\Models\Branch;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Services\Activation\ActivationApprovalService;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationProjectService;
use App\Support\Activation\ActivationXmlDocumentClassifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Helpers/ActivationTestHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('classificador identifica inutilização de numeração', function () {
    $xml = '<?xml version="1.0"?><ProcInutNFe xmlns="http://www.portalfiscal.inf.br/nfe"><inutNFe/></ProcInutNFe>';
    $result = ActivationXmlDocumentClassifier::classify($xml);

    expect($result['kind'])->toBe(ActivationXmlDocumentClassifier::KIND_INUTILIZATION)
        ->and($result['message'])->toContain('inutilização');
});

test('classificador identifica NFS-e para o pipeline', function () {
    $xml = '<?xml version="1.0"?><NFSe xmlns="http://example.com"><Numero>1</Numero></NFSe>';
    $result = ActivationXmlDocumentClassifier::classify($xml);

    expect($result['kind'])->toBe(ActivationXmlDocumentClassifier::KIND_NFSE)
        ->and(ActivationXmlDocumentClassifier::isSkippedKind($result['kind']))->toBeFalse();
});

test('pipeline gera propostas de título para parcelas da NF-e', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'Parcelas'], auth()->id());
        $upload = UploadedFile::fake()->createWithContent('gedore.xml', $xml);
        app(ActivationFilePipelineService::class)->receive($project, $upload);

        expect(
            $project->proposals()->where('kind', ActivationProposalKind::FinancialTitle)->count(),
        )->toBeGreaterThan(0);
    });
});

test('aprovação de parceiro vincula fiscal e título pode ser criado', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'Vínculo'], auth()->id());
        $file = app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('gedore.xml', $xml),
        );

        expect($file->state)->toBe(ActivationFileState::Effected);

        satisfyActivationFiscalGate($project);

        $partnerProposal = $project->proposals()
            ->where('kind', ActivationProposalKind::Partner)
            ->where('natural_key', 'like', '%:supplier')
            ->firstOrFail();
        app(ActivationApprovalService::class)->approve($partnerProposal);

        $file->refresh();
        expect($file->fiscalDocument?->partner_id)->not->toBeNull();

        $titleProposal = $project->proposals()
            ->where('kind', ActivationProposalKind::FinancialTitle)
            ->where('status', 'pending')
            ->first();

        app(ActivationApprovalService::class)->approve($titleProposal);

        expect(FinancialTitle::query()->where('fiscal_document_id', $file->fiscal_document_id)->exists())->toBeTrue();
    });
});

test('bulk approve ignora conflitos e aprova propostas novas', function () {
    withTenant(function () {
        $project = ActivationProject::query()->create(['name' => 'Bulk']);

        $project->proposals()->create([
            'kind' => ActivationProposalKind::Partner,
            'status' => 'pending',
            'review_state' => 'ready',
            'match_status' => 'new',
            'natural_key' => 'partner:12345678000199:supplier',
            'payload' => [
                'name' => 'Bulk Supplier',
                'document' => '12.345.678/0001-99',
                'is_supplier' => true,
            ],
        ]);

        satisfyActivationFiscalGate($project);

        $count = app(ActivationApprovalService::class)->approvePending($project->id, ActivationProposalKind::Partner);

        expect($count)->toBe(1)
            ->and(Partner::query()->where('document_digits', '12345678000199')->exists())->toBeTrue();
    });
});
