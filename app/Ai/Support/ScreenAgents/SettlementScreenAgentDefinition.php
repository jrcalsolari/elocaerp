<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\SettlementCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class SettlementScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'financial-settlements';
    }

    public function label(): string
    {
        return 'Baixas financeiras';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de baixas — listar recebimentos/pagamentos confirmados, totais, estornar baixa ou registrar baixa em título aberto. '
            .'Use agent=financial-settlements na delegação.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = array_filter([
            'delegated_agent' => $this->key(),
            'route' => 'financial.settlements.index',
            'search' => $params['search'] ?? null,
            'tql' => $params['tql'] ?? null,
            'summary_card' => $params['summary_card'] ?? null,
            'financial_settlement_id' => $params['financial_settlement_id'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        return AiAssistantContext::fromArray(
            app(ConversationEntityStore::class)->mergeConversationContext($conversationContext, $incoming),
        );
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return SettlementCopilotAgent::make(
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
            'Quanto foi baixado este mês?',
            'Liste as últimas baixas de recebimento',
            'Estorne a baixa selecionada',
        ];
    }
}
