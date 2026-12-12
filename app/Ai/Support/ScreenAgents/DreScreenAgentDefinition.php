<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\DreCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class DreScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'financial-dre';
    }

    public function label(): string
    {
        return 'DRE';
    }

    public function description(): Stringable|string
    {
        return 'Agente do DRE — receitas, despesas, margens e comparação mensal/anual com base em lançamentos de caixa por plano de contas. '
            .'Use agent=financial-dre na delegação.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = array_filter([
            'delegated_agent' => $this->key(),
            'route' => 'financial.reports.dre',
            'month' => $params['month'] ?? null,
            'compare' => $params['compare'] ?? null,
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
        return DreCopilotAgent::make(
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
            'Compare o DRE com o mês anterior',
            'Qual a margem líquida deste mês?',
            'Explique a maior linha de despesa',
        ];
    }
}
