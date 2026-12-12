<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FinancialAccountToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class FinancialAccountCopilotAgent implements Agent, Conversational, HasTools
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
        $search = $this->context->search ?: '—';

        return <<<PROMPT
Você é o Assistente IA de contas financeiras do Gestão Hub.

Busca atual: {$search}

Como operar:
1. GetFinancialAccountSchemaTool na 1ª mensagem.
2. QueryFinancialAccountsTool antes de criar — nome deve ser único.
3. CreateFinancialAccountTool e UpdateFinancialAccountTool pedem confirmação na interface antes de gravar (o usuário confirma no cartão).
4. DeleteFinancialAccountTool exige confirmação na UI.
5. Campos bancários e CNAB são opcionais; type: bank|cash|investment.
{$this->sharedExportInstructions()}
{$this->sharedConductInstructions()}
PROMPT;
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
        return $this->withSharedTools(
            app(FinancialAccountToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
