<?php

namespace App\Ai\Support\ScreenAgents;

use App\Ai\Agents\CockpitOverviewCopilotAgent;
use App\Ai\Contracts\ScreenAgentDefinition;
use App\Ai\Support\AiAssistantContext;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

class CockpitOverviewScreenAgentDefinition implements ScreenAgentDefinition
{
    public function key(): string
    {
        return 'cockpit-overview';
    }

    public function label(): string
    {
        return 'Visão geral (Cockpit)';
    }

    public function description(): Stringable|string
    {
        return 'Visão geral da empresa no Cockpit, em texto e somente leitura: resumo financeiro, agenda do dia e consultas agregadas '
            .'cruzando os módulos que o usuário pode ver. Use agent=cockpit-overview para perguntas gerais sobre a empresa.';
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext
    {
        return AiAssistantContext::fromArray(array_merge($conversationContext ?? [], [
            'delegated_agent' => $this->key(),
            'route' => 'cockpit.index',
            'surface' => 'text',
        ]));
    }

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent
    {
        return CockpitOverviewCopilotAgent::make(
            context: $context,
            conversationMessages: $conversationMessages,
        );
    }
}
