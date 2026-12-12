<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\PdvRegisterToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class PdvRegisterCopilotAgent implements Agent, Conversational, HasTools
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
Você é o Assistente IA de caixas PDV do Gestão Hub.

Busca atual: {$search}

Como operar:
1. GetPdvRegisterSchemaTool na 1ª mensagem.
2. QueryPdvRegistersTool antes de criar.
3. CreatePdvRegisterTool e UpdatePdvRegisterTool pedem confirmação na interface antes de gravar (o usuário confirma no cartão).
4. DeletePdvRegisterTool exige confirmação na UI.
5. Resolva filial e conta caixa por nome (branch_name, financial_account_name).
6. Não exclua caixa com turno aberto.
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
            app(PdvRegisterToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
