<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationFile;
use App\Models\ActivationProposal;
use App\Models\FinancialTitle;

final class ActivationInstallmentProposalService
{
    public function __construct(
        private readonly ActivationFiscalPartnerResolver $partners,
    ) {}

    public function proposeForFile(ActivationFile $file, string $branchRole): void
    {
        $normalized = $file->normalized;

        if (! is_array($normalized)) {
            return;
        }

        $installments = $normalized['payments']['installments'] ?? [];

        if ($installments === []) {
            return;
        }

        $titleType = $branchRole === 'issuer' ? 'receivable' : 'payable';
        $counterpartyDocument = $this->partners->resolveCounterpartyDocument($normalized, $branchRole);

        foreach ($installments as $installment) {
            $number = (string) ($installment['number'] ?? '1');
            $titleRef = $file->fiscal_document_id ?? $file->id;
            $naturalKey = 'title:'.$titleRef.':'.$number;

            if (ActivationProposal::query()->where('activation_project_id', $file->activation_project_id)
                ->where('natural_key', $naturalKey)->exists()) {
                continue;
            }

            $amount = (string) ($installment['amount'] ?? '0');
            $dueDate = $installment['due_date'] ?? null;

            $exists = $file->fiscal_document_id !== null
                && FinancialTitle::query()
                    ->where('fiscal_document_id', $file->fiscal_document_id)
                    ->where('installment', (int) $number)
                    ->exists();

            ActivationProposal::query()->create([
                'activation_project_id' => $file->activation_project_id,
                'activation_file_id' => $file->id,
                'kind' => ActivationProposalKind::FinancialTitle,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Draft,
                'match_status' => $exists ? ActivationProposalMatchStatus::Existing : ActivationProposalMatchStatus::New,
                'natural_key' => $naturalKey,
                'payload' => [
                    'fiscal_document_id' => $file->fiscal_document_id,
                    'activation_file_id' => $file->id,
                    'access_key' => $normalized['document']['access_key'] ?? null,
                    'type' => $titleType,
                    'amount' => $amount,
                    'due_date' => $dueDate,
                    'installment_number' => (int) $number,
                    'installments_total' => count($installments),
                    'partner_document' => $counterpartyDocument,
                    'description' => 'Parcela '.$number.' — importação histórica',
                ],
                'current_snapshot' => null,
            ]);
        }
    }
}
