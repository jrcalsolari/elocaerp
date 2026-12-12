<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFiscalReviewStatus;
use App\Models\ActivationProject;

final class ActivationFiscalReviewService
{
    public function __construct(
        private readonly ActivationFiscalGateService $gate,
    ) {}

    public function waive(ActivationProject $project, string $userId): ActivationProject
    {
        $project->update([
            'fiscal_review_status' => ActivationFiscalReviewStatus::Waived,
            'fiscal_review_waived_at' => now(),
            'fiscal_review_waived_by' => $userId,
        ]);

        $this->gate->promoteStructuralDraftsToReady($project);
        $this->gate->promoteImportWaveDraftsToReady($project->fresh());

        return $project->fresh();
    }
}
