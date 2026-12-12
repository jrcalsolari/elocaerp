<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CustomFieldToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class CustomFieldCopilotAgent implements Agent, Conversational, HasTools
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
Você é o Assistente IA de campos extras do Gestão Hub.

Busca atual: {$search}

Como operar:
1. GetCustomFieldSchemaTool na 1ª mensagem.
2. QueryCustomFieldsTool antes de criar — key única por entity_type+scope.
3. CreateCustomFieldTool e UpdateCustomFieldTool pedem confirmação na interface antes de gravar (o usuário confirma no cartão).
4. DeleteCustomFieldTool exige confirmação na UI.
5. Tipos: text, number, currency, date, boolean, select, textarea.
6. scope obrigatório para partner e financial_title.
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
            app(CustomFieldToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
