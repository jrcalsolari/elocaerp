<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationImplantationPhase;
use App\Models\ActivationProject;

final class ActivationImplantationPhaseService
{
    public function deriveForProject(ActivationProject $project, string $currentStep): ActivationImplantationPhase
    {
        if ($project->import_committed_at !== null) {
            return ActivationImplantationPhase::Imported;
        }

        $stored = $project->implantation_phase;

        if ($stored instanceof ActivationImplantationPhase && $stored === ActivationImplantationPhase::Failed) {
            return ActivationImplantationPhase::Failed;
        }

        return match ($currentStep) {
            'collect' => ActivationImplantationPhase::Collecting,
            'diagnostico' => ActivationImplantationPhase::Diagnostic,
            'propostas' => ActivationImplantationPhase::Proposals,
            'confirmacao' => ActivationImplantationPhase::Confirmation,
            'historico', 'resultado' => ActivationImplantationPhase::Imported,
            default => ActivationImplantationPhase::Collecting,
        };
    }

    public function syncPhase(ActivationProject $project, ActivationImplantationPhase $phase): void
    {
        if ($project->implantation_phase !== $phase) {
            $project->update(['implantation_phase' => $phase]);
        }
    }
}
