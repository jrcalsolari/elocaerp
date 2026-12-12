<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Ai\Support\TaxGroupPayloadValidator;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Enums\FinancialTitleType;
use App\Enums\PartnerType;
use App\Enums\RecordOrigin;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Ncm;
use App\Models\OperationNature;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\TaxGroup;
use App\Services\Fiscal\TaxGroupRulesService;
use App\Services\Partner\PartnerService;
use App\Services\Product\ProductService;
use App\Support\Activation\ActivationExecution;
use App\Support\Authorization\PermissionChecker;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ActivationApprovalService
{
    public function __construct(
        private readonly PartnerService $partners,
        private readonly ProductService $products,
        private readonly ActivationFiscalPartnerLinkService $fiscalPartnerLink,
        private readonly ActivationCommercialHistoricalService $commercialHistorical,
        private readonly ActivationFiscalProductLinkService $fiscalProductLink,
        private readonly TaxGroupRulesService $taxGroupRules,
        private readonly TaxGroupPayloadValidator $taxGroupPayloadValidator,
        private readonly ActivationFiscalGateService $fiscalGate,
        private readonly ActivationTaxGroupMatchService $taxGroupMatch,
    ) {}

    public function approve(ActivationProposal $proposal): ActivationProposal
    {
        if ($proposal->status !== ActivationProposalStatus::Pending) {
            throw new InvalidArgumentException('Proposta não está pendente.');
        }

        $this->fiscalGate->assertProposalReviewable($proposal);

        return ActivationExecution::run(function () use ($proposal) {
            $this->assertFiscalPermissions($proposal);

            $subject = match ($proposal->kind) {
                ActivationProposalKind::Partner => $this->approvePartner($proposal),
                ActivationProposalKind::Product => $this->approveProduct($proposal),
                ActivationProposalKind::OperationNature => $this->approveNature($proposal),
                ActivationProposalKind::FinancialTitle => $this->approveFinancialTitle($proposal),
                ActivationProposalKind::CommercialDocument => $this->approveCommercialDocument($proposal),
                ActivationProposalKind::TaxGroupCreate => $this->approveTaxGroupCreate($proposal),
                ActivationProposalKind::TaxGroupRules => $this->approveTaxGroupRules($proposal),
                ActivationProposalKind::ProductTaxGroup => $this->approveProductTaxGroup($proposal),
                ActivationProposalKind::FiscalFinding => $this->approveFiscalFinding($proposal),
                ActivationProposalKind::Branch,
                ActivationProposalKind::Warehouse,
                ActivationProposalKind::PaymentMethod,
                ActivationProposalKind::ProductSupplier => throw new InvalidArgumentException(
                    'Use a confirmação de importação para este tipo de proposta.',
                ),
            };

            $proposal->update([
                'status' => ActivationProposalStatus::Approved,
                'subject_type' => $subject::class,
                'subject_id' => $subject->getKey(),
            ]);

            $project = $proposal->project()->first();

            if ($project !== null) {
                $this->fiscalGate->promoteImportWaveDraftsToReady($project);
            }

            return $proposal->fresh();
        });
    }

    public function reject(ActivationProposal $proposal): ActivationProposal
    {
        $proposal->update(['status' => ActivationProposalStatus::Rejected]);

        return $proposal->fresh();
    }

    public function countApprovablePending(string $projectId, ?ActivationProposalKind $kind = null): int
    {
        return $this->approvablePendingQuery($projectId, $kind)->count();
    }

    public function countBulkAcceptApprovable(string $projectId, ?ActivationProposalKind $kind = null): int
    {
        $project = ActivationProject::query()->findOrFail($projectId);

        return $this->bulkAcceptApprovableQuery($project, $kind)->count();
    }

    public function acceptApprovablePending(string $projectId, ?ActivationProposalKind $kind = null): int
    {
        $project = ActivationProject::query()->findOrFail($projectId);

        if ($kind !== null && $kind->requiresFullFiscalReviewBeforeApproval()) {
            $this->fiscalGate->assertCanApproveImportWave($project);
        } elseif ($kind !== null && $kind->requiresFiscalGateBeforeApproval()) {
            $this->fiscalGate->assertCanApproveCadastros($project);
        }

        $processed = $this->acceptApprovablePendingChunk($projectId, $kind, PHP_INT_MAX);

        if ($processed === 0) {
            throw new InvalidArgumentException('Nenhuma proposta elegível para aceite em massa no momento.');
        }

        return $processed;
    }

    public function acceptApprovablePendingChunk(string $projectId, ?ActivationProposalKind $kind, int $limit): int
    {
        $project = ActivationProject::query()->findOrFail($projectId);

        if ($kind !== null && $kind->requiresFullFiscalReviewBeforeApproval()) {
            $this->fiscalGate->assertCanApproveImportWave($project);
        } elseif ($kind !== null && $kind->requiresFiscalGateBeforeApproval()) {
            $this->fiscalGate->assertCanApproveCadastros($project);
        }

        $decisions = app(ActivationProposalDecisionService::class);
        $query = $this->bulkAcceptApprovableQuery($project, $kind);
        $count = 0;
        $limit = max(1, $limit);

        foreach ($query->orderBy('created_at')->limit($limit)->get() as $proposal) {
            try {
                $decisions->accept($proposal);
                $count++;
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        return $count;
    }

    public function approvePending(string $projectId, ?ActivationProposalKind $kind = null): int
    {
        $project = ActivationProject::query()->findOrFail($projectId);

        if ($kind !== null && $kind->requiresFullFiscalReviewBeforeApproval()) {
            $this->fiscalGate->assertCanApproveImportWave($project);
        } elseif ($kind !== null && $kind->requiresFiscalGateBeforeApproval()) {
            $this->fiscalGate->assertCanApproveCadastros($project);
        }

        return $this->approvePendingChunk($projectId, $kind, PHP_INT_MAX);
    }

    public function approvePendingChunk(string $projectId, ?ActivationProposalKind $kind, int $limit): int
    {
        $project = ActivationProject::query()->findOrFail($projectId);

        if ($kind !== null && $kind->requiresFullFiscalReviewBeforeApproval()) {
            $this->fiscalGate->assertCanApproveImportWave($project);
        } elseif ($kind !== null && $kind->requiresFiscalGateBeforeApproval()) {
            $this->fiscalGate->assertCanApproveCadastros($project);
        }

        $query = $this->approvablePendingQuery($projectId, $kind);
        $count = 0;
        $limit = max(1, $limit);

        foreach ($query->orderBy('created_at')->limit($limit)->get() as $proposal) {
            try {
                $this->approve($proposal);
                $count++;
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        return $count;
    }

    private function approvablePendingQuery(string $projectId, ?ActivationProposalKind $kind): Builder
    {
        $query = ActivationProposal::query()
            ->where('activation_project_id', $projectId)
            ->where('status', ActivationProposalStatus::Pending)
            ->where(function ($builder) {
                $builder->whereNull('decision')
                    ->orWhere('decision', ActivationProposalDecision::Pending);
            })
            ->where('match_status', '!=', ActivationProposalMatchStatus::Conflict->value)
            ->where(function ($builder) {
                $builder->where('review_state', ActivationProposalReviewState::Ready)
                    ->orWhereIn('kind', [
                        ActivationProposalKind::FiscalFinding,
                        ActivationProposalKind::TaxGroupCreate,
                        ActivationProposalKind::TaxGroupRules,
                        ActivationProposalKind::ProductTaxGroup,
                        ActivationProposalKind::Branch,
                        ActivationProposalKind::Warehouse,
                        ActivationProposalKind::ProductSupplier,
                        ActivationProposalKind::PaymentMethod,
                    ]);
            });

        if ($kind !== null) {
            $query->where('kind', $kind);
        } else {
            // Achados fiscais pedem ciência explícita: ficam fora do "aprovar tudo", mas o lote do próprio tipo os registra.
            $query->where('kind', '!=', ActivationProposalKind::FiscalFinding->value);
        }

        return $query;
    }

    private function bulkAcceptApprovableQuery(ActivationProject $project, ?ActivationProposalKind $kind): Builder
    {
        $summary = $this->fiscalGate->summary($project);
        $canImportWave = (bool) ($summary['can_approve_import_wave'] ?? false);
        $cadastrosAllowed = (bool) ($summary['can_approve_structural'] ?? true);

        $query = $this->approvablePendingQuery((string) $project->id, $kind);

        if (! $canImportWave) {
            $query->whereNotIn('kind', [
                ActivationProposalKind::CommercialDocument,
                ActivationProposalKind::FinancialTitle,
            ]);
        }

        if (! $cadastrosAllowed) {
            $query->whereNotIn('kind', [
                ActivationProposalKind::Partner,
                ActivationProposalKind::Product,
                ActivationProposalKind::OperationNature,
            ]);
        }

        return $query;
    }

    private function approvePartner(ActivationProposal $proposal): Partner
    {
        $payload = $proposal->payload;
        $digits = BrazilianInputNormalizer::digitsOnly($payload['document'] ?? null) ?? '';
        $existing = Partner::query()->where('document_digits', $digits)->first();

        $type = strlen($digits) === 11 ? PartnerType::Pf : PartnerType::Pj;

        $data = [
            'name' => $payload['name'] ?? 'Parceiro',
            'trade_name' => $payload['trade_name'] ?? null,
            'document' => $payload['document'] ?? $digits,
            'type' => $type->value,
            'email' => $payload['email'] ?? null,
            'state_registration' => $payload['state_registration'] ?? null,
            'status' => 'active',
            'record_origin' => RecordOrigin::ActivationImport,
            'is_client' => (bool) ($payload['is_client'] ?? false),
            'is_supplier' => (bool) ($payload['is_supplier'] ?? false),
            'is_carrier' => (bool) ($payload['is_carrier'] ?? false),
        ];

        if ($existing === null) {
            $partner = $this->partners->create($data);
            $this->fiscalPartnerLink->linkPartner($partner);

            return $partner;
        }

        if ($proposal->match_status === ActivationProposalMatchStatus::Conflict) {
            throw new InvalidArgumentException('Conflito de parceiro exige revisão manual antes da aprovação.');
        }

        $partner = $this->partners->attachRolesAndUpdate($existing, $data);
        $this->fiscalPartnerLink->linkPartner($partner);

        return $partner;
    }

    private function approveProduct(ActivationProposal $proposal): Product
    {
        $payload = $proposal->payload;

        if ($proposal->match_status === ActivationProposalMatchStatus::Conflict) {
            throw new InvalidArgumentException('Conflito de produto exige revisão manual antes da aprovação.');
        }

        if (! empty($payload['existing_product_id'])) {
            $product = Product::query()->findOrFail($payload['existing_product_id']);
            $supplierDigits = BrazilianInputNormalizer::digitsOnly($payload['supplier_document'] ?? null);
            $supplier = $supplierDigits
                ? Partner::query()->where('document_digits', $supplierDigits)->first()
                : null;

            if ($supplier && ($payload['supplier_code'] ?? '') !== '') {
                ProductSupplier::query()->create([
                    'product_id' => $product->id,
                    'partner_id' => $supplier->id,
                    'supplier_sku' => (string) $payload['supplier_code'],
                    'is_primary' => false,
                ]);
            }

            $this->fiscalProductLink->linkApprovedProduct($proposal, $product);

            return $product;
        }

        $ncmId = null;
        $ncmDigits = Ncm::normalizeCode((string) ($payload['ncm'] ?? ''));

        if ($ncmDigits !== null) {
            $ncmId = Ncm::query()->where('code', $ncmDigits)->value('id');
        }

        $data = [
            'sku' => 'ACT-'.Str::upper(Str::substr((string) Str::uuid(), 0, 8)),
            'name' => $payload['name'] ?? 'Produto',
            'unit' => $payload['unit'] ?? 'UN',
            'gtin' => $payload['gtin'] ?? null,
            'ncm_id' => $ncmId,
            'status' => 'active',
            'sale_enabled' => true,
            'record_origin' => RecordOrigin::ActivationImport,
        ];

        $suppliers = [];
        $supplierDigits = BrazilianInputNormalizer::digitsOnly($payload['supplier_document'] ?? null);
        $supplier = $supplierDigits
            ? Partner::query()->where('document_digits', $supplierDigits)->first()
            : null;

        if ($supplier && ($payload['supplier_code'] ?? '')) {
            $suppliers[] = [
                'partner_id' => $supplier->id,
                'supplier_sku' => (string) $payload['supplier_code'],
                'is_primary' => true,
            ];
        }

        $data['suppliers'] = $suppliers;

        $product = $this->products->create($data);
        $this->fiscalProductLink->linkApprovedProduct($proposal, $product);

        return $product;
    }

    private function approveCommercialDocument(ActivationProposal $proposal): CommercialDocument
    {
        if ($proposal->match_status === ActivationProposalMatchStatus::Conflict) {
            throw new InvalidArgumentException('Conflito na proposta comercial — resolva referências ou cadastros antes de aprovar.');
        }

        return $this->commercialHistorical->materialize($proposal);
    }

    private function approveFinancialTitle(ActivationProposal $proposal): FinancialTitle
    {
        $payload = $proposal->payload;
        $digits = BrazilianInputNormalizer::digitsOnly($payload['partner_document'] ?? null);
        $partner = $digits
            ? Partner::query()->where('document_digits', $digits)->first()
            : null;

        if ($partner === null) {
            throw new InvalidArgumentException('Aprove o parceiro vinculado antes de criar o título.');
        }

        $type = FinancialTitleType::tryFrom((string) ($payload['type'] ?? 'payable'))
            ?? FinancialTitleType::Payable;

        return FinancialTitle::query()->create([
            'type' => $type,
            'status' => 'open',
            'partner_id' => $partner->id,
            'fiscal_document_id' => $payload['fiscal_document_id'] ?? null,
            'amount' => $payload['amount'] ?? 0,
            'gross_amount' => $payload['amount'] ?? 0,
            'due_date' => $payload['due_date'] ?? now()->toDateString(),
            'issue_date' => now()->toDateString(),
            'description' => $payload['description'] ?? 'Título — Implanter Agent',
            'installment' => (int) ($payload['installment_number'] ?? 1),
            'installments_total' => (int) ($payload['installments_total'] ?? 1),
        ]);
    }

    private function approveNature(ActivationProposal $proposal): OperationNature
    {
        $payload = $proposal->payload;

        return OperationNature::query()->create([
            'name' => $payload['name'] ?? 'Natureza sugerida',
            'pattern' => $payload['pattern'] ?? 'sale',
            'direction' => $payload['direction'] ?? 'outbound',
            'cfop_internal' => $payload['cfop_internal'] ?? null,
            'cfop_interstate' => $payload['cfop_interstate'] ?? null,
            'active' => true,
        ]);
    }

    private function approveTaxGroupCreate(ActivationProposal $proposal): TaxGroup
    {
        $payload = $proposal->payload;
        $validated = $this->taxGroupPayloadValidator->validateForCreate($payload);

        if (! $validated['valid']) {
            throw new InvalidArgumentException(implode(' ', $validated['errors']));
        }

        $data = $validated['payload'];

        $existing = $this->taxGroupMatch->findMatchingGroup($data);

        if ($existing !== null) {
            return $existing;
        }

        if (($data['is_default'] ?? false) === true) {
            TaxGroup::query()->update(['is_default' => false]);
        }

        $taxGroup = TaxGroup::query()->create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'active' => $data['active'] ?? true,
            'is_default' => $data['is_default'] ?? false,
        ]);

        $this->taxGroupRules->sync($taxGroup, $data);

        return $taxGroup;
    }

    private function approveTaxGroupRules(ActivationProposal $proposal): TaxGroup
    {
        $payload = $proposal->payload;
        $taxGroupId = (string) ($payload['tax_group_id'] ?? '');

        if ($taxGroupId === '') {
            throw new InvalidArgumentException('Informe o grupo tributário na proposta.');
        }

        $taxGroup = TaxGroup::query()->findOrFail($taxGroupId);
        $validated = $this->taxGroupPayloadValidator->validateForUpdate($payload);

        if (! $validated['valid']) {
            throw new InvalidArgumentException(implode(' ', $validated['errors']));
        }

        $this->taxGroupRules->sync($taxGroup, $validated['payload']);

        return $taxGroup->fresh();
    }

    private function approveProductTaxGroup(ActivationProposal $proposal): Product
    {
        $payload = $proposal->payload;
        $productId = (string) ($payload['product_id'] ?? '');
        $taxGroupId = (string) ($payload['default_tax_group_id'] ?? '');

        if ($taxGroupId === '' && is_string($payload['tax_group_create_natural_key'] ?? null)) {
            $taxGroupId = (string) ActivationProposal::query()
                ->where('activation_project_id', $proposal->activation_project_id)
                ->where('natural_key', $payload['tax_group_create_natural_key'])
                ->where('status', ActivationProposalStatus::Approved)
                ->value('subject_id');
        }

        if ($productId === '' || $taxGroupId === '') {
            throw new InvalidArgumentException('Produto e grupo tributário são obrigatórios. Aprove o novo grupo tributário sugerido antes do vínculo.');
        }

        $product = Product::query()->findOrFail($productId);
        TaxGroup::query()->findOrFail($taxGroupId);

        $product->update(['default_tax_group_id' => $taxGroupId]);

        return $product->fresh();
    }

    private function approveFiscalFinding(ActivationProposal $proposal): ActivationProject
    {
        return ActivationProject::query()->findOrFail($proposal->activation_project_id);
    }

    private function assertFiscalPermissions(ActivationProposal $proposal): void
    {
        $required = match ($proposal->kind) {
            ActivationProposalKind::TaxGroupCreate => 'fiscal.tax_groups.create',
            ActivationProposalKind::TaxGroupRules => 'fiscal.tax_groups.update',
            ActivationProposalKind::ProductTaxGroup => 'fiscal.tax_groups.update',
            default => null,
        };

        if ($required === null) {
            return;
        }

        $user = auth()->user();

        if ($user === null && ActivationExecution::isActive()) {
            return;
        }

        if ($user === null) {
            abort(403);
        }

        if (! PermissionChecker::userCan($user, $required)) {
            throw new InvalidArgumentException('Sem permissão fiscal para esta aprovação.');
        }
    }
}
