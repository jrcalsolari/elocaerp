<?php

namespace App\Ai\Runtime;

/**
 * Teto de passos (tool calls) por turno conforme o papel do agente, lido de ai_assistant.max_steps.
 * Sem isso o SDK libera até 25 passos, o que encarece turnos que se perdem em buscas.
 */
trait LimitsAgentSteps
{
    public function maxSteps(): int
    {
        return (int) config('ai_assistant.max_steps.'.$this->agentRole(), 10);
    }

    protected function agentRole(): string
    {
        return 'screen';
    }
}
