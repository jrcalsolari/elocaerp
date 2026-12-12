<?php

declare(strict_types=1);

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\ActivationCopilotAgent;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use App\Support\Activation\ActivationProductName;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class ActivationScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function key(): string
    {
        return 'activation';
    }

    public function label(): string
    {
        return ActivationProductName::DISPLAY_NAME;
    }

    public function description(): Stringable|string
    {
        return 'Copilot de diagnóstico da implantação histórica — arquivos XML, propostas, conflitos e checklist de prontidão (sem aprovação automática).';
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
        return ActivationCopilotAgent::make(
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
            'Qual o status do projeto e o que falta para concluir?',
            'Quantas propostas comerciais pendentes há?',
            'Existem arquivos com erro ou conflitos de cadastro?',
        ];
    }
}
