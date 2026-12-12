<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use App\Models\ActivationProposal;

final class ActivationFiscalProposalUpsertService
{
    public function upsert(
        string $projectId,
        ActivationProposalKind $kind,
        string $naturalKey,
        array $payload,
        ?string $activationFileId = null,
        ?array $snapshot = null,
        ActivationProposalMatchStatus $matchStatus = ActivationProposalMatchStatus::New,
    ): ActivationProposal {
        return ActivationProposal::query()->updateOrCreate(
            [
                'activation_project_id' => $projectId,
                'natural_key' => $naturalKey,
            ],
            [
                'activation_file_id' => $activationFileId,
                'kind' => $kind,
                'status' => ActivationProposalStatus::Pending,
                'review_state' => ActivationProposalReviewState::Ready,
                'match_status' => $matchStatus,
                'payload' => $payload,
                'current_snapshot' => $snapshot,
            ],
        );
    }
}
