<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Models\Agent;

final class AgentInstructionComposer
{
    /**
     * Texto completo para o modelo de IA (sistema + missão personalizada).
     */
    public static function forExecution(Agent $agent): string
    {
        $mission = trim((string) $agent->instructions);

        if ($mission === '') {
            return AgentGlobalInstructions::text();
        }

        return AgentGlobalInstructions::text()."\n\n".$mission;
    }

    /**
     * Apenas a missão persistida (o que o usuário vê e edita).
     */
    public static function missionOnly(Agent $agent): string
    {
        return trim((string) $agent->instructions);
    }
}
