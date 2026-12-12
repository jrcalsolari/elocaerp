<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\FormRequiredFieldCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class FormRequiredFieldScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'form-required-fields';
    }

    public function label(): string
    {
        return 'Campos obrigatórios';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de campos obrigatórios — marcar campos exigidos por módulo e escopo.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => 'settings.form-required-fields.index',
            'entity_type' => $params['entity_type'] ?? $params['entityType'] ?? null,
            'scope' => $params['scope'] ?? null,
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
        return FormRequiredFieldCopilotAgent::make(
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
            'Liste campos configuráveis deste módulo',
            'Torne o campo e-mail obrigatório',
            'Remova obrigatoriedade do campo celular',
        ];
    }
}
