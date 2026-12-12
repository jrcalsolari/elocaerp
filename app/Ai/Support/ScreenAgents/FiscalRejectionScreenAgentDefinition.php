<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\FiscalRejectionCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class FiscalRejectionScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'fiscal-nfe-rejection';
    }

    public function label(): string
    {
        return 'Analista de rejeição NF-e';
    }

    public function description(): Stringable|string
    {
        return 'Diagnóstico de cStat/xMotivo, parametrização RN-FAT-04 e correções assistidas na rejeição da NF-e.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = [
            'route' => 'fiscal.rejection',
            'selected_agent' => $params['selected_agent'] ?? 'fiscal-nfe-rejection',
            'fiscal_document_id' => $params['fiscal_document_id'] ?? null,
            'commercial_document_id' => $params['commercial_document_id'] ?? null,
            'rejection_detail' => $params['rejection_detail'] ?? null,
        ];

        if (($incoming['selected_agent'] ?? '') === 'partners') {
            $incoming['partner_role'] = $params['partner_role'] ?? 'clients';
        }

        $merged = app(ConversationEntityStore::class)->mergeConversationContext($conversationContext, $incoming);

        if (isset($params['entities']) && is_array($params['entities'])) {
            $merged['entities'] = array_merge($merged['entities'] ?? [], $params['entities']);
        }

        return AiAssistantContext::fromArray($merged);
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return FiscalRejectionCopilotAgent::make(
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
            'O que preciso corrigir para reenviar a NF-e?',
            'Pode corrigir no cadastro por mim?',
            'Quero reenviar a nota depois da correção.',
        ];
    }
}
