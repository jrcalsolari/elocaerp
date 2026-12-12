<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\ContractTemplateCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class ContractTemplateScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'contract-templates';
    }

    public function label(): string
    {
        return 'Modelos de contrato';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de modelos de contrato — cadastro, edição de conteúdo e exclusão.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => 'fiscal.contract-templates.index',
        ];

        return AiAssistantContext::fromArray(
            app(ConversationEntityStore::class)->mergeConversationContext($conversationContext, $incoming),
        );
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return ContractTemplateCopilotAgent::make(
            context: $context,
            conversationMessages: $conversationMessages,
        );
    }

    /**
     * @return list<string>
     */
    public function suggestions(AiAssistantContext $context): array
    {
        return [
            'Crie modelo Contrato de locação padrão',
            'Liste modelos de contrato ativos',
            'Renomeie o modelo Contrato locação',
        ];
    }
}
