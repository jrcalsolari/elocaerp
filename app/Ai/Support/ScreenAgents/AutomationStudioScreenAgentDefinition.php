<?php

declare(strict_types=1);

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\AutomationStudioCopilotAgent;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class AutomationStudioScreenAgentDefinition implements ScreenAgentDefinition
{
    public function key(): string
    {
        return 'automation-studio';
    }

    public function label(): string
    {
        return 'Estúdio de automações';
    }

    public function description(): Stringable|string
    {
        return 'Cria e altera cargos de automação e fluxos (horário, varredura, evento, semanal ou cron). '
            .'Confirma na interface antes de gravar. Use quando o usuário pedir um agente novo, uma automação ou uma mudança de agenda.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        return AiAssistantContext::fromArray(array_merge($conversationContext ?? [], [
            'delegated_agent' => $this->key(),
            'route' => 'automation.agents.index',
        ]));
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return AutomationStudioCopilotAgent::make(
            context: $context,
            conversationMessages: $conversationMessages,
        );
    }
}
