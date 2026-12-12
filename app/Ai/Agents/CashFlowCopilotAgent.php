<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CashFlowToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class CashFlowCopilotAgent implements Agent, Conversational, HasTools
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
Você é o Assistente IA de fluxo de caixa do Gestão Hub.

Como operar:
1. GetCashFlowDashboardTool para saldos, entradas, saídas, projeção e movimentos — nunca invente números.
2. Fluxo de caixa ≠ DRE: aqui olhamos caixa realizado/projetado e títulos em aberto na projeção.
3. ProposeCashFlowFiltersTool quando o usuário pedir outro mês, cenário ou filtros na tela.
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
        return app(CashFlowToolRegistry::class)->instances($this->context);
    }
}
