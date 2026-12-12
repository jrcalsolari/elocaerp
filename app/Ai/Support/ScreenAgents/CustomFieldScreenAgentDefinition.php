<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\CustomFieldCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class CustomFieldScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'custom-fields';
    }

    public function label(): string
    {
        return 'Campos extras';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de campos extras — criar, alterar e excluir campos personalizados.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => 'settings.custom-fields.index',
            'search' => $params['search'] ?? null,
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
        return CustomFieldCopilotAgent::make(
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
            'Crie campo texto "observacao" para parceiros clientes',
            'Liste campos extras de produtos',
            'Desative o campo "referencia_interna"',
        ];
    }
}
