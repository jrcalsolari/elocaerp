<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\PaymentMethodCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class PaymentMethodScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'payment-methods';
    }

    public function label(): string
    {
        return 'Formas de pagamento';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de formas de pagamento — criar, alterar e excluir PIX, boleto, cartão…';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => 'settings.payment-methods.index',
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
        return PaymentMethodCopilotAgent::make(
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
            'Cadastre PIX à vista, disponível no PDV',
            'Liste as formas de pagamento ativas',
            'Crie boleto bancário com 3 parcelas',
        ];
    }
}
