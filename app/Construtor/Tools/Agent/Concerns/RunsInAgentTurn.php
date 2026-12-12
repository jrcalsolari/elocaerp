<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent\Concerns;

use App\Construtor\Runtime\AgentRun;

/**
 * Base das tools do agente do Construtor: escopo do turno (página, usuário, rascunho) e JSON.
 */
trait RunsInAgentTurn
{
    public function __construct(
        protected readonly AgentRun $run,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function json(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';
    }

    protected function buildOnly(): ?string
    {
        return $this->run->isPlanMode()
            ? $this->json(['error' => 'Modo plano: não edite arquivos. Termine com ProposePlanTool; o usuário confirma antes da construção.'])
            : null;
    }
}
