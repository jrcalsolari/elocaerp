<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\ServiceCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class ServiceScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'services';
    }

    public function label(): string
    {
        return 'Serviços';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de serviços — cadastro, alteração, exclusão e consulta de serviços comerciais.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => 'services.index',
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
        return ServiceCopilotAgent::make(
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
            'Cadastre o serviço Manutenção SKU MAN-001 a R$ 150, unidade HR',
            'Quantos serviços ativos existem?',
            'Filtre serviços com preço acima de 100',
        ];
    }
}
