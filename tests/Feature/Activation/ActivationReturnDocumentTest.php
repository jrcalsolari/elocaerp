<?php

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Services\Activation\ActivationApprovalService;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationNfeNormalizer;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Helpers/ActivationTestHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('devolução sem NF referenciada gera proposta comercial em conflito', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $base = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $xml = str_replace('<finNFe>1</finNFe>', '<finNFe>4</finNFe>', $base);

        $project = app(ActivationProjectService::class)->create(['name' => 'Devolução'], auth()->id());
        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('dev.xml', $xml),
        );

        $proposal = $project->proposals()
            ->where('kind', ActivationProposalKind::CommercialDocument)
            ->first();

        expect($proposal)->not->toBeNull()
            ->and($proposal->payload['commercial_type'])->toBe('purchase')
            ->and($proposal->match_status)->toBe(ActivationProposalMatchStatus::Conflict);
    });
});

test('devolução referenciando fiscal existente deixa proposta sem conflito', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $base = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $normalized = app(ActivationNfeNormalizer::class)->normalize($base);
        $refKey = $normalized['document']['access_key'];

        FiscalDocument::query()->create([
            'type' => 'nf_purchase',
            'status' => 'imported',
            'access_key' => $refKey,
            'model' => '55',
            'number' => '111',
            'subtotal' => 100,
            'tax_total' => 0,
            'total' => 100,
            'gross_amount' => 100,
            'net_amount' => 100,
        ]);

        $xml = str_replace('<finNFe>1</finNFe>', '<finNFe>4</finNFe>', $base);
        $xml = str_replace(
            '<ide>',
            '<ide><NFref><refNFe>'.$refKey.'</refNFe></NFref>',
            $xml,
        );

        $project = app(ActivationProjectService::class)->create(['name' => 'Devolução ref'], auth()->id());
        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('dev2.xml', $xml),
        );

        $proposal = $project->proposals()
            ->where('kind', ActivationProposalKind::CommercialDocument)
            ->first();

        expect($proposal->match_status)->toBe(ActivationProposalMatchStatus::New)
            ->and($proposal->payload['referenced_fiscal_id'])->not->toBeNull();
    });
});

test('devolução referenciada materializa compra histórica após aprovar parceiro', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $base = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $normalized = app(ActivationNfeNormalizer::class)->normalize($base);
        $refKey = $normalized['document']['access_key'];

        FiscalDocument::query()->create([
            'type' => 'nf_purchase',
            'status' => 'imported',
            'access_key' => $refKey,
            'model' => '55',
            'number' => '111',
            'subtotal' => 100,
            'tax_total' => 0,
            'total' => 100,
            'gross_amount' => 100,
            'net_amount' => 100,
        ]);

        $xml = str_replace('<finNFe>1</finNFe>', '<finNFe>4</finNFe>', $base);
        $xml = str_replace(
            '<ide>',
            '<ide><NFref><refNFe>'.$refKey.'</refNFe></NFref>',
            $xml,
        );

        $project = app(ActivationProjectService::class)->create(['name' => 'Devolução materializar'], auth()->id());
        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('dev-mat.xml', $xml),
        );

        $commercialProposal = $project->proposals()
            ->where('kind', ActivationProposalKind::CommercialDocument)
            ->firstOrFail();

        $partnerProposal = $project->proposals()
            ->where('kind', ActivationProposalKind::Partner)
            ->where('natural_key', 'like', '%:supplier')
            ->firstOrFail();

        app(ActivationApprovalService::class)->approve($partnerProposal);

        foreach ($project->proposals()->where('kind', ActivationProposalKind::Product)->where('status', 'pending')->get() as $productProposal) {
            if ($productProposal->match_status->value !== 'conflict') {
                app(ActivationApprovalService::class)->approve($productProposal);
            }
        }

        satisfyActivationFiscalGate($project);

        $approved = app(ActivationApprovalService::class)->approve($commercialProposal->fresh());
        $doc = CommercialDocument::query()->findOrFail($approved->subject_id);

        expect($doc->type)->toBe(CommercialDocumentType::PurchaseOrder)
            ->and($doc->metadata['activation_import'] ?? false)->toBeTrue()
            ->and($doc->metadata['referenced_fiscal_id'] ?? null)->not->toBeNull()
            ->and($doc->metadata['skip_stock'] ?? false)->toBeTrue();
    });
});

test('proposta comercial em conflito não pode ser aprovada', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $base = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $xml = str_replace('<finNFe>1</finNFe>', '<finNFe>4</finNFe>', $base);

        $project = app(ActivationProjectService::class)->create(['name' => 'Devolução bloqueio'], auth()->id());
        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('dev-block.xml', $xml),
        );

        $proposal = $project->proposals()
            ->where('kind', ActivationProposalKind::CommercialDocument)
            ->firstOrFail();

        expect(fn () => app(ActivationApprovalService::class)->approve($proposal))
            ->toThrow(InvalidArgumentException::class);
    });
});
