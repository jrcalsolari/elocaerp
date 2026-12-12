<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\PriceTableCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class PriceTableScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'price-tables';
    }

    public function label(): string
    {
        return 'Tabelas de preço';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de tabelas de preço — criar tabelas de venda/locação e definir preços por produto/SKU.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => 'commercial.price-tables.index',
        ];

        if (! empty($params['price_table_id'])) {
            $incoming['price_table_id'] = $params['price_table_id'];
        }

        return AiAssistantContext::fromArray(
            app(ConversationEntityStore::class)->mergeConversationContext($conversationContext, $incoming),
        );
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return PriceTableCopilotAgent::make(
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
            'Crie tabela de venda 2026 e coloque FUR-001 a R$ 350',
            'Liste as tabelas de preço existentes',
            'Crie tabela de locação com faixas 1, 7 e 30 dias',
        ];
    }
}
