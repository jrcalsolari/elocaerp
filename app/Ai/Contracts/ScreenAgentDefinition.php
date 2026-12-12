<?php

namespace App\Ai\Contracts;

use App\Ai\Support\AiAssistantContext;
use App\Models\User;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Stringable;

interface ScreenAgentDefinition
{
    public function key(): string;

    public function label(): string;

    public function description(): Stringable|string;

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>|null  $conversationContext
     */
    public function buildContext(array $params, ?array $conversationContext): AiAssistantContext;

    /**
     * @param  Message[]  $conversationMessages
     */
    public function makeAgent(User $user, AiAssistantContext $context, array $conversationMessages): Agent;
}
