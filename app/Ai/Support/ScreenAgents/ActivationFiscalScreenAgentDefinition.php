<?php

declare(strict_types=1);

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\ActivationFiscalCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use App\Support\Activation\ActivationProductName;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class ActivationFiscalScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'activation.fiscal';
    }

    public function label(): string
    {
        return ActivationProductName::DISPLAY_NAME.' — Fiscal';
    }

    public function description(): Stringable|string
    {
        return 'Análise fiscal do '.ActivationProductName::DISPLAY_NAME.': comparação XML × motor tributário, riscos e propostas de grupos/regras (sem aprovação automática).';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $incoming = array_filter([
            'delegated_agent' => $this->key(),
            'route' => 'platform.activation.index',
            'activation_project_id' => $params['activation_project_id'] ?? null,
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
        return ActivationFiscalCopilotAgent::make(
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
            'Resuma o último relatório fiscal e os maiores riscos.',
            'Quais propostas tributárias estão pendentes?',
            'Explique uma divergência de ICMS entre XML e motor.',
        ];
    }
}
