<?php

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Services\Activation\ActivationApprovalService;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationNfeNormalizer;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Helpers/ActivationTestHelpers.php';
require_once __DIR__.'/../../Helpers/ActivationNfeFixtures.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('NF-e com filial emitente classifica devolução como sale_return', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $saleKey = '43250396736350001242550000001734511486716480';
        $returnKey = '43250396736350001242550000001734511486716481';

        $purchase = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $saleXml = activationNfeXmlWithAccessKey(
            activationNfeXmlBranchAsIssuer($purchase),
            $saleKey,
        );

        $returnXml = activationNfeXmlAsDevolucao($saleXml, $saleKey, $returnKey, $saleKey);

        $project = app(ActivationProjectService::class)->create(['name' => 'Devolução venda'], auth()->id());

        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('venda.xml', $saleXml),
        );

        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('dev-venda.xml', $returnXml),
        );

        $returnProposal = $project->proposals()
            ->where('kind', ActivationProposalKind::CommercialDocument)
            ->get()
            ->first(fn ($proposal) => ($proposal->payload['commercial_type'] ?? '') === 'sale_return');

        expect($returnProposal)->not->toBeNull()
            ->and($returnProposal->match_status)->toBe(ActivationProposalMatchStatus::New)
            ->and($returnProposal->payload['referenced_fiscal_id'])->not->toBeNull();
    });
});

test('devolução de venda materializa sale_return com vínculo à venda de origem', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $saleKey = '43250396736350001242550000001734511486716482';
        $returnKey = '43250396736350001242550000001734511486716483';

        $purchase = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $saleXml = activationNfeXmlWithAccessKey(
            activationNfeXmlBranchAsIssuer($purchase),
            $saleKey,
        );
        $returnXml = activationNfeXmlAsDevolucao($saleXml, $saleKey, $returnKey, $saleKey);

        $project = app(ActivationProjectService::class)->create(['name' => 'Devolução materializada'], auth()->id());

        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('venda2.xml', $saleXml),
        );

        $saleProposal = $project->proposals()
            ->where('kind', ActivationProposalKind::CommercialDocument)
            ->get()
            ->first(fn ($proposal) => ($proposal->payload['commercial_type'] ?? '') === 'sale');

        expect($saleProposal)->not->toBeNull();

        $clientProposal = $project->proposals()
            ->where('kind', ActivationProposalKind::Partner)
            ->where('natural_key', 'like', '%:client')
            ->firstOrFail();

        satisfyActivationFiscalGate($project);

        app(ActivationApprovalService::class)->approve($clientProposal);

        foreach ($project->proposals()->where('kind', ActivationProposalKind::Product)->where('status', 'pending')->get() as $productProposal) {
            if ($productProposal->match_status->value !== 'conflict') {
                app(ActivationApprovalService::class)->approve($productProposal);
            }
        }

        $saleApproved = app(ActivationApprovalService::class)->approve($saleProposal);
        $saleDoc = CommercialDocument::query()->findOrFail($saleApproved->subject_id);

        expect($saleDoc->type)->toBe(CommercialDocumentType::Sale);

        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('dev-venda2.xml', $returnXml),
        );

        $returnProposal = $project->proposals()
            ->where('kind', ActivationProposalKind::CommercialDocument)
            ->get()
            ->first(fn ($proposal) => ($proposal->payload['commercial_type'] ?? '') === 'sale_return');

        expect($returnProposal)->not->toBeNull()
            ->and($returnProposal->payload['origin_commercial_id'] ?? null)->toBe($saleDoc->id);

        satisfyActivationFiscalGate($project);

        $returnApproved = app(ActivationApprovalService::class)->approve($returnProposal);
        $returnDoc = CommercialDocument::query()->findOrFail($returnApproved->subject_id);

        expect($returnDoc->type)->toBe(CommercialDocumentType::SaleReturn)
            ->and($returnDoc->origin_document_id)->toBe($saleDoc->id)
            ->and($returnDoc->metadata['skip_stock'] ?? false)->toBeTrue();

        $normalized = app(ActivationNfeNormalizer::class)->normalize($returnXml);
        expect($normalized['document']['fin_nfe'] ?? null)->toBe('4');
    });
});

test('venda emitida pela própria empresa ainda sem filial gravada não vira fornecedor dos próprios produtos', function () {
    config(['activation.defer_erp_commit' => true]);

    withTenant(function () {
        Branch::query()->where('document_digits', '72708896008')->forceDelete();

        $purchase = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $saleXml = activationNfeXmlWithAccessKey(
            activationNfeXmlBranchAsIssuer($purchase),
            '43250396736350001242550000001734511486716490',
        );

        $project = app(ActivationProjectService::class)->create(['name' => 'Implantação vazia'], auth()->id());

        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('venda.xml', $saleXml),
        );

        $products = $project->proposals()->where('kind', ActivationProposalKind::Product)->get();

        expect($project->proposals()->where('natural_key', 'partner:72708896008:supplier')->exists())->toBeFalse()
            ->and($products)->not->toBeEmpty()
            ->and($products->pluck('payload.supplier_document')->filter()->all())->toBe([]);
    });
});
