<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\ScreenCopilotAgent;
use App\Ai\Catalog\Entities\EntityAgentSpec;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

/**
 * Definição de tela gerada a partir do catálogo de entidades: dispensa uma classe por tela.
 */
class SpecScreenAgentDefinition implements ScreenAgentDefinition
{
    public function __construct(private readonly EntityAgentSpec $spec) {}

    public function key(): string
    {
        return $this->spec->key;
    }

    public function label(): string
    {
        return ucfirst($this->spec->label);
    }

    public function description(): Stringable|string
    {
        return $this->spec->description;
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        return AiAssistantContext::fromArray(
            app(ConversationEntityStore::class)->mergeConversationContext($conversationContext, array_filter([
                'delegated_agent' => $this->key(),
                'route' => $this->spec->route,
                'search' => $params['search'] ?? null,
                'tql' => $params['tql'] ?? null,
            ])),
        );
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return new ScreenCopilotAgent($this->spec, $context, $conversationMessages);
    }
}
