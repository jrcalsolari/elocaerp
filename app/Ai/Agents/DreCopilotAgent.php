<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\DreToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class DreCopilotAgent implements Agent, Conversational, HasTools
{
    use HasSharedAssistantTools;
    use LimitsAgentSteps;
    use Promptable;

    /**
     * @param  Message[]  $conversationMessages
     */
    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly array $conversationMessages = [],
    ) {}

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
Você é o Assistente IA de DRE do Gestão Hub.

Como operar:
1. GetDreDashboardTool para receitas, despesas, margens e comparação — nunca invente números.
2. DRE usa lançamentos de caixa por plano de contas (dre_group); não confundir com fluxo de caixa operacional.
3. ProposeDreFiltersTool para mudar mês ou comparar com mês/ano anterior na tela.
PROMPT.$this->sharedConductInstructions();
    }

    /**
     * @return Message[]
     */
    public function messages(): iterable
    {
        return $this->conversationMessages;
    }

    /**
     * @return Tool[]
     */
    public function tools(): iterable
    {
        return app(DreToolRegistry::class)->instances($this->context);
    }
}
