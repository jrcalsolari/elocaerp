<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\TaxGroupCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class TaxGroupScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'tax-groups';
    }

    public function label(): string
    {
        return 'Grupos tributários';
    }

    public function description(): Stringable|string
    {
        return 'Agente da tela de grupos tributários — cadastro, regras ICMS/IPI/PIS/COFINS/IBS-CBS e exclusão.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => 'fiscal.tax-groups.index',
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
        return TaxGroupCopilotAgent::make(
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
            'Crie tributação Lucro Real com ICMS CST 00 18%',
            'Liste as tributações ativas',
            'Defina Simples Nacional como padrão',
        ];
    }
}
