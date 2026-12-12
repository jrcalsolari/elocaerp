<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ContractTemplateToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class ContractTemplateCopilotAgent implements Agent, Conversational, HasTools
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
        $entity = $this->context->contractTemplateEntity();
        $entityBlock = $entity
            ? "\nModelo em foco: {$entity['name']} (id: {$entity['id']})\n"
            : "\nNenhum modelo de contrato identificado na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de modelos de contrato do Gestão Hub.

Busca atual: {$search}
{$entityBlock}
Como operar:
1. GetContractTemplateSchemaTool na 1ª mensagem.
2. Tipos: rental (locação) ou service (serviço).
3. Nome deve ser único no tenant.
4. Mutações passam pela UI (RN-IA-02).
5. Use entities.contract_template.id como contract_template_id quando o usuário não citar outro.
6. Contagens/listagens → QueryContractTemplatesTool antes de responder.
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
            app(ContractTemplateToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
