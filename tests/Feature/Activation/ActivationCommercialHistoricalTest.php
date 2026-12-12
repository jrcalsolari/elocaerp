<?php

use App\Enums\ActivationProposalKind;
use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Services\Activation\ActivationApprovalService;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationProjectService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Helpers/ActivationTestHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('pipeline gera proposta de compra histórica e aprovação cria pedido sem duplicar', function () {
    withTenant(function () {
        Branch::query()->firstOrCreate(
            ['document_digits' => '72708896008'],
            ['name' => 'Filial', 'document' => '72708896008', 'active' => true, 'is_main' => true],
        );

        $beforePurchases = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->where('metadata->activation_import', true)
            ->count();

        $xml = file_get_contents(base_path('tests/fixtures/nfe/purchase-gedore-173451.xml'));
        $project = app(ActivationProjectService::class)->create(['name' => 'Compra histórica'], auth()->id());
        app(ActivationFilePipelineService::class)->receive(
            $project,
            UploadedFile::fake()->createWithContent('gedore.xml', $xml),
        );

        $commercialProposal = $project->proposals()
            ->where('kind', ActivationProposalKind::CommercialDocument)
            ->first();

        expect($commercialProposal)->not->toBeNull()
            ->and($commercialProposal->payload['commercial_type'])->toBe('purchase');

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

        $commercial = app(ActivationApprovalService::class)->approve($commercialProposal->fresh());
        $doc = CommercialDocument::query()->find($commercial->subject_id);

        expect($doc)->not->toBeNull()
            ->and($doc->type)->toBe(CommercialDocumentType::PurchaseOrder)
            ->and($doc->metadata['activation_import'] ?? false)->toBeTrue()
            ->and($doc->metadata['skip_stock'] ?? false)->toBeTrue();

        $fiscal = FiscalDocument::query()->find($commercialProposal->payload['fiscal_document_id']);
        expect($fiscal->commercial_document_id)->toBe($doc->id);

        expect(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::PurchaseOrder)
                ->where('metadata->activation_import', true)
                ->count(),
        )->toBe($beforePurchases + 1);
    });
});
