<?php

namespace App\Ai\Runtime;

use App\Ai\Capabilities\Results\ResultBlockSummarizer;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;

/**
 * Histórico que os agentes recebem: as mensagens MAIS RECENTES da conversa, em ordem cronológica.
 *
 * A mensagem do turno atual já foi gravada antes do agente rodar e é enviada como prompt; por isso,
 * por padrão, a última mensagem do usuário fica de fora para não chegar duplicada ao modelo.
 */
class ConversationHistory
{
    /**
     * @return Message[]
     */
    public static function recent(AiConversation $conversation, int $limit, bool $excludeCurrentUserMessage = true): array
    {
        $limit = max(1, $limit);

        $messages = $conversation->messages()
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit + ($excludeCurrentUserMessage ? 1 : 0))
            ->get()
            ->reverse()
            ->values();

        if ($excludeCurrentUserMessage && $messages->last()?->role === 'user') {
            $messages->pop();
        }

        return $messages
            ->slice(-$limit)
            ->filter(fn (AiMessage $message) => trim((string) $message->content) !== '')
            ->map(fn (AiMessage $message) => $message->role === 'user'
                ? new UserMessage($message->content)
                : new AssistantMessage(self::assistantContent($message)))
            ->values()
            ->all();
    }

    /**
     * Resposta do assistente + resumo dos blocos estruturados que ela mostrou na tela.
     */
    private static function assistantContent(AiMessage $message): string
    {
        $blocks = $message->metadata['blocks'] ?? null;

        if (! is_array($blocks) || $blocks === []) {
            return $message->content;
        }

        return trim($message->content."\n\n".ResultBlockSummarizer::summarize($blocks));
    }
}
