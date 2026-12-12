<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Models\Agent;
use Laravel\Ai\Contracts\Agent as LlmAgent;
use Laravel\Ai\Providers\Tools\WebFetch;
use Laravel\Ai\Providers\Tools\WebSearch;

/**
 * Runtime LLM para agentes com selo de internet (execução sob demanda no fluxo).
 */
final class AgentLlmRuntime
{
    /**
     * @return list<object>
     */
    public function internetToolsFor(Agent $agent): array
    {
        if (! $agent->internet_access) {
            return [];
        }

        return [
            (new WebSearch)->max(5),
            new WebFetch,
        ];
    }

    public function makeAgent(Agent $agent, LlmAgent $inner): LlmAgent
    {
        return $inner;
    }
}
