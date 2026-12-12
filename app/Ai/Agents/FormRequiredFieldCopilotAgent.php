<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FormRequiredFieldToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class FormRequiredFieldCopilotAgent implements Agent, Conversational, HasTools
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
        $entityType = $this->context->context['entity_type'] ?? '—';
        $scope = $this->context->context['scope'] ?? '—';

        return <<<PROMPT
Você é o Assistente IA de campos obrigatórios do Gestão Hub.

Módulo atual: {$entityType}
Escopo atual: {$scope}

Como operar:
1. GetFormRequiredFieldsTool na 1ª mensagem — catálogo do módulo/escopo.
2. SetFormRequiredFieldTool altera um campo por vez (confirmação na UI).
3. Recuse alterar campos com lock !== none (sistema/condicional).
4. Após salvar, a página recarrega automaticamente.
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
            app(FormRequiredFieldToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
