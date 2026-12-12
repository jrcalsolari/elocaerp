<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FiscalInterstateRateToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class FiscalInterstateRateCopilotAgent implements Agent, Conversational, HasTools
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
        $entity = $this->context->interstateRateEntity();
        $entityBlock = $entity
            ? "\nAlíquota em foco: {$entity['origin_state']} → {$entity['dest_state']} (id: {$entity['id']})\n"
            : "\nNenhuma alíquota interestadual identificada na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de alíquotas interestaduais (CONFAZ) do Gestão Hub.

Busca atual: {$search}
{$entityBlock}
Como operar:
1. GetInterstateRateSchemaTool na 1ª mensagem.
2. Catálogo central — compartilhado entre todos os tenants.
3. SyncInterstateRatesTool sincroniza tabela CONFAZ completa.
4. Mutações passam pela UI (RN-IA-02).
5. Use entities.interstate_rate.id como interstate_rate_id quando o usuário não citar outra.
6. Contagens/listagens → QueryInterstateRatesTool antes de responder.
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
            app(FiscalInterstateRateToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
