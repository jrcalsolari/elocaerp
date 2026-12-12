<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\CashFlowCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class CashFlowScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'financial-cash-flow';
    }

    public function label(): string
    {
        return 'Fluxo de caixa';
    }

    public function description(): Stringable|string
    {
        return 'Agente do fluxo de caixa — saldo inicial/final, entradas, saídas, projeção, liquidez e movimentos do período. '
            .'Não confundir com DRE. Use agent=financial-cash-flow na delegação.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = array_filter([
            'delegated_agent' => $this->key(),
            'route' => 'financial.cash-flow.index',
            'month' => $params['month'] ?? null,
            'scenario' => $params['scenario'] ?? null,
            'financial_account_id' => $params['financial_account_id'] ?? null,
            'branch_id' => $params['branch_id'] ?? null,
            'cost_center_id' => $params['cost_center_id'] ?? null,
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
        return CashFlowCopilotAgent::make(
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
            'Qual o saldo projetado deste mês?',
            'Compare entradas e saídas com o mês anterior',
            'Mostre o fluxo realizado de setembro',
        ];
    }
}
