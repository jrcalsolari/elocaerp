<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProposal;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Support\Brazilian\BrazilianInputNormalizer;

final class ActivationBranchWarehouseProposalService
{
    public function __construct(
        private readonly ActivationBranchResolver $branches,
    ) {}

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function proposeForFile(ActivationFile $file, array $normalized, string $branchRole): void
    {
        $resolution = $this->branches->resolveForDocument($normalized);
        $participant = $this->tenantParticipant($normalized, $branchRole, $resolution);

        if ($participant === null) {
            return;
        }

        $digits = BrazilianInputNormalizer::digitsOnly($participant['document'] ?? null);

        if ($digits === null || strlen($digits) < 11) {
            return;
        }

        $projectId = (string) $file->activation_project_id;
        $branchKey = 'branch:'.$digits;
        $existingBranch = Branch::query()->where('document_digits', $digits)->where('active', true)->first();

        $branchPayload = [
            'document' => $participant['document'] ?? '',
            'document_digits' => $digits,
            'name' => $participant['name'] ?? $participant['trade_name'] ?? 'Filial '.$digits,
            'trade_name' => $participant['trade_name'] ?? null,
            'state_registration' => $participant['state_registration'] ?? null,
            'address' => $participant['address'] ?? [],
            'branch_role' => $branchRole,
            'is_main' => ! Branch::query()->where('active', true)->exists(),
        ];

        $branchMatch = $existingBranch !== null
            ? ActivationProposalMatchStatus::Existing
            : ActivationProposalMatchStatus::New;

        $branchDecision = $existingBranch !== null
            ? ActivationProposalDecision::Accepted
            : ActivationProposalDecision::Pending;

        $this->upsertProposal(
            $projectId,
            $file,
            ActivationProposalKind::Branch,
            $branchKey,
            $branchMatch,
            $branchDecision,
            $branchPayload,
            $existingBranch !== null ? [
                'id' => $existingBranch->id,
                'name' => $existingBranch->name,
                'document' => $existingBranch->document,
            ] : null,
        );

        $warehouseKey = 'warehouse:branch:'.$digits.':default';
        $warehouseQuery = $existingBranch !== null
            ? Warehouse::query()->where('branch_id', $existingBranch->id)->where('active', true)
            : null;

        $existingWarehouse = $warehouseQuery?->orderByRaw("CASE WHEN code = 'DEP01' THEN 0 ELSE 1 END")->first();

        $warehousePayload = [
            'branch_document_digits' => $digits,
            'branch_id' => $existingBranch?->id,
            'name' => 'Depósito Principal',
            'code' => 'DEP01',
        ];

        $warehouseMatch = $existingWarehouse !== null
            ? ActivationProposalMatchStatus::Existing
            : ActivationProposalMatchStatus::New;

        $warehouseDecision = $existingWarehouse !== null
            ? ActivationProposalDecision::Accepted
            : ($existingBranch !== null ? ActivationProposalDecision::Pending : ActivationProposalDecision::Pending);

        if ($existingBranch !== null && $existingWarehouse !== null) {
            $warehouseDecision = ActivationProposalDecision::Accepted;
        }

        $this->upsertProposal(
            $projectId,
            $file,
            ActivationProposalKind::Warehouse,
            $warehouseKey,
            $warehouseMatch,
            $warehouseDecision,
            $warehousePayload,
            $existingWarehouse !== null ? [
                'id' => $existingWarehouse->id,
                'name' => $existingWarehouse->name,
                'code' => $existingWarehouse->code,
            ] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @param  array{branch: Branch|null, role: string|null, error: string|null}  $resolution
     * @return array<string, mixed>|null
     */
    private function tenantParticipant(array $normalized, string $branchRole, array $resolution): ?array
    {
        if ($resolution['branch'] !== null) {
            $role = $resolution['role'] === 'recipient' ? 'recipient' : 'issuer';

            return $normalized['participants'][$role] ?? null;
        }

        return $normalized['participants'][$branchRole === 'recipient' ? 'recipient' : 'issuer'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $snapshot
     */
    private function upsertProposal(
        string $projectId,
        ActivationFile $file,
        ActivationProposalKind $kind,
        string $naturalKey,
        ActivationProposalMatchStatus $matchStatus,
        ActivationProposalDecision $decision,
        array $payload,
        ?array $snapshot,
    ): void {
        $existing = ActivationProposal::query()
            ->where('activation_project_id', $projectId)
            ->where('natural_key', $naturalKey)
            ->first();

        if ($existing !== null) {
            if ($existing->status !== ActivationProposalStatus::Pending) {
                return;
            }

            if ($decision === ActivationProposalDecision::Accepted && $existing->decision === null) {
                $existing->update(['decision' => ActivationProposalDecision::Accepted]);
            }

            return;
        }

        ActivationProposal::query()->create([
            'activation_project_id' => $projectId,
            'activation_file_id' => $file->id,
            'kind' => $kind,
            'status' => ActivationProposalStatus::Pending,
            'review_state' => ActivationProposalReviewState::Ready,
            'decision' => $decision,
            'match_status' => $matchStatus,
            'natural_key' => $naturalKey,
            'payload' => $payload,
            'current_snapshot' => $snapshot,
        ]);
    }
}
