<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\StatusDefinitionToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class StatusDefinitionCopilotAgent implements Agent, Conversational, HasTools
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
Você é o Assistente IA de situações do Gestão Hub.

Busca atual: {$search}

Como operar:
1. GetStatusDefinitionSchemaTool na 1ª mensagem.
2. QueryStatusDefinitionsTool antes de criar — key única por entity_type.
3. CreateStatusDefinitionTool e UpdateStatusDefinitionTool pedem confirmação na interface antes de gravar (o usuário confirma no cartão).
4. DeleteStatusDefinitionTool exige confirmação na UI.
5. is_default desmarca outros do mesmo módulo.
6. Cores: gray, green, red, amber, blue, indigo, purple.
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
            app(StatusDefinitionToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
