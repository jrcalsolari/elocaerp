<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\ReportHubCopilotAgent;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class ReportHubScreenAgentDefinition implements ScreenAgentDefinition
{
    public function key(): string
    {
        return 'report-hub';
    }

    public function label(): string
    {
        return 'Hub de relatórios';
    }

    public function description(): Stringable|string
    {
        return 'Indica e abre o relatório certo do hub para uma pergunta de negócio (inadimplência, estoque, comissões, contratos, fiscal). '
            .'Use agent=report-hub quando o usuário pedir um relatório.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        return AiAssistantContext::fromArray(array_merge($conversationContext ?? [], [
            'delegated_agent' => $this->key(),
            'route' => 'platform.report-hub.index',
        ]));
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return ReportHubCopilotAgent::make(
            context: $context,
            conversationMessages: $conversationMessages,
        );
    }
}
