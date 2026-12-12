<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Enums\ActivationImplantationPhase;
use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalStatus;
use App\Enums\RecordOrigin;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\ActivationProposal;
use App\Models\Branch;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\Warehouse;
use App\Services\Organization\BranchService;
use App\Support\Activation\ActivationExecution;
use App\Support\Activation\ActivationFileChunkWalker;
use App\Support\Activation\ActivationXmlProductIdentity;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

final class ActivationImportCommitService
{
    /**
     * @var list<ActivationProposalKind>
     */
    private const KIND_ORDER = [
        ActivationProposalKind::Branch,
        ActivationProposalKind::Warehouse,
        ActivationProposalKind::Partner,
        ActivationProposalKind::Product,
        ActivationProposalKind::OperationNature,
        ActivationProposalKind::PaymentMethod,
        ActivationProposalKind::ProductSupplier,
        ActivationProposalKind::TaxGroupCreate,
        ActivationProposalKind::TaxGroupRules,
        ActivationProposalKind::ProductTaxGroup,
        ActivationProposalKind::CommercialDocument,
        ActivationProposalKind::FinancialTitle,
    ];

    public function __construct(
        private readonly ActivationApprovalService $approval,
        private readonly ActivationFiscalEffectService $fiscalEffect,
        private readonly ActivationBranchResolver $branches,
        private readonly BranchService $branchService,
        private readonly ActivationImplantationPhaseService $phases,
        private readonly ActivationProjectProgressBroadcaster $progress,
    ) {}

    public function countPendingImport(ActivationProject $project): int
    {
        return $this->pendingImportQuery($project)->count();
    }

    /**
     * @return array{committed: int, failed: int, errors: list<string>, remaining: int}
     */
    public function commitChunk(ActivationProject $project, int $limit): array
    {
        if ($project->import_committed_at !== null) {
            throw new InvalidArgumentException('Este projeto já foi importado.');
        }

        $this->ensureConfirmationPhase($project);

        $committed = 0;
        $failed = 0;
        $errors = [];
        $limit = max(1, $limit);

        foreach ($this->orderedPendingImportQuery($project)->limit($limit)->get() as $proposal) {
            try {
                DB::transaction(function () use ($proposal): void {
                    $this->materializeAcceptedProposal($proposal);
                    $proposal->update(['decision' => ActivationProposalDecision::Committed]);
                });
                $committed++;
            } catch (Throwable $exception) {
                $failed++;
                $errors[] = $proposal->natural_key.': '.$exception->getMessage();
                $proposal->update(['decision' => ActivationProposalDecision::CommitFailed]);
            }
        }

        $remaining = $this->countPendingImport($project);

        return [
            'committed' => $committed,
            'failed' => $failed,
            'errors' => $errors,
            'remaining' => $remaining,
        ];
    }

    /**
     * Etapa final: documentos fiscais já recebidos e conclusão do projeto.
     *
     * @return array{committed: int, failed: int, errors: list<string>}
     */
    public function finalizeImport(ActivationProject $project): array
    {
        if ($project->import_committed_at !== null) {
            throw new InvalidArgumentException('Este projeto já foi importado.');
        }

        if ($this->countPendingImport($project) > 0) {
            throw new InvalidArgumentException('Ainda há propostas aceitas aguardando gravação.');
        }

        try {
            DB::transaction(function () use ($project): void {
                $this->commitStagedFiscalDocuments($project);

                $project->update([
                    'import_committed_at' => now(),
                    'implantation_phase' => ActivationImplantationPhase::Imported,
                ]);
            });
        } catch (Throwable $exception) {
            if ($project->import_committed_at === null) {
                $this->phases->syncPhase($project, ActivationImplantationPhase::Confirmation);
            }

            throw $exception;
        } finally {
            $this->progress->dispatch((string) $project->id, null, 'import_commit');
        }

        return [
            'committed' => 0,
            'failed' => 0,
            'errors' => [],
        ];
    }

    /**
     * @return array{committed: int, failed: int, errors: list<string>}
     */
    public function commit(ActivationProject $project): array
    {
        $committed = 0;
        $failed = 0;
        $errors = [];

        while ($this->countPendingImport($project) > 0) {
            $chunk = $this->commitChunk($project, PHP_INT_MAX);
            $committed += $chunk['committed'];
            $failed += $chunk['failed'];
            $errors = [...$errors, ...$chunk['errors']];
        }

        $this->finalizeImport($project);

        return [
            'committed' => $committed,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    private function ensureConfirmationPhase(ActivationProject $project): void
    {
        if ($project->implantation_phase !== ActivationImplantationPhase::Confirmation) {
            $this->phases->syncPhase($project, ActivationImplantationPhase::Confirmation);
        }
    }

    private function pendingImportQuery(ActivationProject $project): Builder
    {
        return ActivationProposal::query()
            ->where('activation_project_id', $project->id)
            ->where('status', ActivationProposalStatus::Pending)
            ->where('decision', ActivationProposalDecision::Accepted);
    }

    private function orderedPendingImportQuery(ActivationProject $project): Builder
    {
        $kindOrder = array_map(fn (ActivationProposalKind $kind) => $kind->value, self::KIND_ORDER);
        $case = 'CASE kind ';
        foreach ($kindOrder as $index => $kindValue) {
            $case .= "WHEN '{$kindValue}' THEN {$index} ";
        }
        $case .= 'ELSE '.count($kindOrder).' END';

        return $this->pendingImportQuery($project)
            ->orderByRaw($case)
            ->orderBy('created_at');
    }

    private function materializeAcceptedProposal(ActivationProposal $proposal): void
    {
        $kind = $proposal->kind;

        if ($kind === ActivationProposalKind::Branch) {
            $this->commitBranch($proposal);

            return;
        }

        if ($kind === ActivationProposalKind::Warehouse) {
            $this->commitWarehouse($proposal);

            return;
        }

        if ($kind === ActivationProposalKind::PaymentMethod) {
            $this->commitPaymentMethod($proposal);

            return;
        }

        if ($kind === ActivationProposalKind::ProductSupplier) {
            $this->commitProductSupplier($proposal);

            return;
        }

        $this->approval->approve($proposal->fresh());
    }

    private function commitBranch(ActivationProposal $proposal): void
    {
        if ($proposal->subject_id !== null) {
            return;
        }

        $payload = $proposal->payload ?? [];
        $digits = $payload['document_digits'] ?? BrazilianInputNormalizer::digitsOnly($payload['document'] ?? null);

        $existing = $digits
            ? Branch::query()->where('document_digits', $digits)->first()
            : null;

        if ($existing !== null) {
            $proposal->update([
                'status' => ActivationProposalStatus::Approved,
                'subject_type' => Branch::class,
                'subject_id' => $existing->id,
            ]);

            return;
        }

        ActivationExecution::run(function () use ($proposal, $payload): void {
            $branch = $this->branchService->create([
                'name' => $payload['name'] ?? 'Filial',
                'trade_name' => $payload['trade_name'] ?? null,
                'document' => $payload['document'] ?? '',
                'state_registration' => $payload['state_registration'] ?? null,
                'address' => $payload['address'] ?? [],
                'active' => true,
                'is_main' => (bool) ($payload['is_main'] ?? false),
                'record_origin' => RecordOrigin::ActivationImport->value,
            ]);

            $proposal->update([
                'status' => ActivationProposalStatus::Approved,
                'subject_type' => Branch::class,
                'subject_id' => $branch->id,
            ]);
        });
    }

    private function commitWarehouse(ActivationProposal $proposal): void
    {
        if ($proposal->subject_id !== null) {
            return;
        }

        $payload = $proposal->payload ?? [];
        $digits = (string) ($payload['branch_document_digits'] ?? '');
        $branch = $payload['branch_id'] ?? null;

        if ($branch === null && $digits !== '') {
            $branchModel = Branch::query()->where('document_digits', $digits)->first();
            $branch = $branchModel?->id;
        }

        if ($branch === null) {
            throw new InvalidArgumentException('Filial do depósito não encontrada.');
        }

        $code = (string) ($payload['code'] ?? 'DEP01');

        $existing = Warehouse::query()
            ->where('code', $code)
            ->first();

        if ($existing === null) {
            $existing = Warehouse::query()
                ->where('branch_id', $branch)
                ->where('code', $code)
                ->first();
        }

        if ($existing !== null) {
            $proposal->update([
                'status' => ActivationProposalStatus::Approved,
                'subject_type' => Warehouse::class,
                'subject_id' => $existing->id,
            ]);

            return;
        }

        $warehouse = Warehouse::query()->create([
            'branch_id' => $branch,
            'name' => $payload['name'] ?? 'Depósito Principal',
            'code' => $code,
            'active' => true,
            'record_origin' => RecordOrigin::ActivationImport->value,
        ]);

        $proposal->update([
            'status' => ActivationProposalStatus::Approved,
            'subject_type' => Warehouse::class,
            'subject_id' => $warehouse->id,
        ]);
    }

    private function commitPaymentMethod(ActivationProposal $proposal): void
    {
        if ($proposal->subject_id !== null) {
            return;
        }

        $payload = $proposal->payload ?? [];
        $existingId = $payload['payment_method_id'] ?? null;

        if ($existingId !== null) {
            $method = PaymentMethod::query()->find($existingId);

            if ($method !== null) {
                $proposal->update([
                    'status' => ActivationProposalStatus::Approved,
                    'subject_type' => PaymentMethod::class,
                    'subject_id' => $method->id,
                ]);

                return;
            }
        }

        $name = (string) ($payload['name'] ?? 'Forma de pagamento');
        $method = PaymentMethod::query()->create([
            'name' => $name,
            'type' => 'other',
            'active' => true,
            'scope' => 'both',
            'available_pdv' => true,
        ]);

        $proposal->update([
            'status' => ActivationProposalStatus::Approved,
            'subject_type' => PaymentMethod::class,
            'subject_id' => $method->id,
        ]);
    }

    private function commitProductSupplier(ActivationProposal $proposal): void
    {
        if ($proposal->subject_id !== null) {
            return;
        }

        $payload = $proposal->payload ?? [];
        $sku = (string) ($payload['supplier_sku'] ?? '');
        $supplierDigits = BrazilianInputNormalizer::digitsOnly($payload['supplier_document'] ?? null);

        if ($supplierDigits !== null && $supplierDigits !== '' && Branch::query()->where('document_digits', $supplierDigits)->exists()) {
            $proposal->update([
                'status' => ActivationProposalStatus::Rejected,
                'decision' => ActivationProposalDecision::Rejected,
                'payload' => array_merge($payload, [
                    'skip_reason' => 'O emitente é a própria empresa: o item é produto próprio, sem vínculo de fornecedor.',
                ]),
            ]);

            return;
        }

        $productId = $payload['product_id'] ?? $this->resolveCommittedProductId($proposal, $payload);
        $partnerId = $payload['partner_id'] ?? (
            $supplierDigits !== null && $supplierDigits !== ''
                ? Partner::query()->where('document_digits', $supplierDigits)->value('id')
                : null
        );

        if ($productId === null || $partnerId === null || $sku === '') {
            throw new InvalidArgumentException('Produto, fornecedor ou SKU ausente na proposta produto×fornecedor.');
        }

        $product = Product::query()->find($productId);
        $partner = Partner::query()->find($partnerId);

        if ($product === null || $partner === null) {
            throw new InvalidArgumentException('Produto ou fornecedor não encontrado para o vínculo.');
        }

        $link = ProductSupplier::query()->firstOrCreate(
            [
                'product_id' => $product->id,
                'partner_id' => $partner->id,
                'supplier_sku' => $sku,
            ],
            ['is_primary' => false],
        );

        $proposal->update([
            'status' => ActivationProposalStatus::Approved,
            'subject_type' => ProductSupplier::class,
            'subject_id' => $link->id,
        ]);
    }

    /**
     * Na gravação adiada o produto ainda não existia quando o vínculo foi proposto: usa o produto gravado nesta importação.
     */
    /**
     * Na gravação adiada o produto ainda não existia quando o vínculo foi proposto: usa o produto gravado nesta importação.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolveCommittedProductId(ActivationProposal $proposal, array $payload): ?string
    {
        $naturalKey = 'product:'.ActivationXmlProductIdentity::key([
            'barcode' => $payload['gtin'] ?? null,
            'supplier_code' => $payload['supplier_sku'] ?? null,
            'description' => $payload['product_description'] ?? null,
        ]);

        $subjectId = ActivationProposal::query()
            ->where('activation_project_id', $proposal->activation_project_id)
            ->where('kind', ActivationProposalKind::Product)
            ->where('natural_key', $naturalKey)
            ->whereNotNull('subject_id')
            ->value('subject_id');

        return $subjectId !== null ? (string) $subjectId : null;
    }

    private function commitStagedFiscalDocuments(ActivationProject $project): void
    {
        ActivationFileChunkWalker::forProject(
            (string) $project->id,
            [ActivationFileState::Staged->value],
            50,
            ['normalized'],
            function (ActivationFile $file): void {
                $normalized = $file->normalized;

                if (! is_array($normalized)) {
                    return;
                }

                try {
                    $resolution = $this->branches->resolveForDocument($normalized);

                    if ($resolution['branch'] === null) {
                        return;
                    }

                    $branchRole = $this->branches->inferBranchRole($normalized);

                    $effect = $this->fiscalEffect->effect($normalized, $resolution['branch'], $branchRole);

                    $file->update([
                        'state' => ActivationFileState::Effected,
                        'fiscal_document_id' => $effect['fiscal']->id,
                        'link_mode' => $effect['link_mode'],
                        'divergences' => $effect['divergences'],
                    ]);
                } catch (Throwable $exception) {
                    $file->update([
                        'state' => ActivationFileState::Error,
                        'processing_errors' => array_merge(
                            (array) ($file->processing_errors ?? []),
                            ['fiscal_effect: '.$exception->getMessage()],
                        ),
                    ]);
                }
            },
        );
    }
}
