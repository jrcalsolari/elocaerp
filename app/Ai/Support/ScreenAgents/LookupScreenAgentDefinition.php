<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\LookupCopilotAgent;
use App\Ai\Catalog\LookupAgentCatalog;
use App\Ai\Contracts\ProvidesScreenSuggestions;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ConversationEntityStore;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class LookupScreenAgentDefinition implements ProvidesScreenSuggestions, ScreenAgentDefinition
{
    public function __construct(
        private readonly string $lookupKey,
    ) {}

    public function key(): string
    {
        return $this->lookupKey;
    }

    public function label(): string
    {
        return app(LookupAgentCatalog::class)->get($this->lookupKey)['label'];
    }

    public function description(): Stringable|string
    {
        $entityLabel = app(LookupAgentCatalog::class)->get($this->lookupKey)['entity_label'];

        return "Agente da tela de {$this->label()} — criar, alterar e excluir {$entityLabel}.";
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        $definition = app(LookupAgentCatalog::class)->get($this->lookupKey);

        $incoming = [
            'delegated_agent' => $this->key(),
            'route' => $definition['route'],
            'lookup_key' => $this->lookupKey,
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
        return LookupCopilotAgent::make(
            context: $context,
            conversationMessages: $conversationMessages,
        );
    }

    /**
     * @return list<string>
     */
    public function suggestions(AiAssistantContext $context): array
    {
        return array_values(app(LookupAgentCatalog::class)->get($this->lookupKey)['suggestions'] ?? []);
    }
}
