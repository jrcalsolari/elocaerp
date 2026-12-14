<?php

namespace App\Services\Ai;

use App\Ai\Runtime\AgentKernel;
use App\Ai\Runtime\ConversationHistory;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

class ConversationCompactor
{
    public function shouldCompact(AiConversation $conversation): bool
    {
        $limit = (int) config('ai_assistant.cockpit.compact_chars', 60000);

        return $this->totalChars($conversation) > $limit;
    }

    public function compact(AiConversation $conversation): void
    {
        if (! $this->shouldCompact($conversation)) {
            return;
        }

        $keepRecent = (int) config('ai_assistant.cockpit.keep_recent_messages', 8);
        $messages = $conversation->messages()->orderBy('created_at')->get();

        if ($messages->count() <= $keepRecent + 2) {
            return;
        }

        $toSummarize = $messages->slice(0, max(0, $messages->count() - $keepRecent));
        $lastSummarized = $toSummarize->last();

        if ($lastSummarized === null) {
            return;
        }

        $existingSummary = data_get($conversation->context, 'summary', '');
        $transcript = $toSummarize->map(fn (AiMessage $m) => strtoupper($m->role).': '.$m->content)->join("\n");

        $summaryAgent = new class implements Agent
        {
            use Promptable;

            public function instructions(): string
            {
                return 'Resuma a conversa abaixo em português do Brasil, preservando fatos, números, filtros e decisões. Seja conciso.';
            }
        };

        $prompt = trim($existingSummary."\n\n".$transcript);
        $response = AiUsageContext::scope(
            ['source' => AiUsageSource::Compaction, 'agent_label' => 'ConversationSummaryAgent'],
            fn () => app(AgentKernel::class)->prompt(
                $summaryAgent,
                Str::limit($prompt, 120000),
                AgentKernel::ROLE_UTILITY,
                ['conversation_id' => $conversation->id, 'user_id' => $conversation->user_id],
                timeout: min(60, (int) config('ai_assistant.timeout', 120)),
            ),
        );

        $context = is_array($conversation->context) ? $conversation->context : [];
        $context['summary'] = trim($response->text);
        $context['compacted_through_message_id'] = $lastSummarized->id;

        $conversation->update(['context' => $context]);

        AiMessage::query()
            ->where('ai_conversation_id', $conversation->id)
            ->whereIn('id', $toSummarize->pluck('id'))
            ->delete();
    }

    /**
     * @return Message[]
     */
    public function historyForAgent(AiConversation $conversation, bool $excludeCurrentUserMessage = true): array
    {
        $keepRecent = (int) config('ai_assistant.cockpit.keep_recent_messages', 8);

        return ConversationHistory::recent($conversation, $keepRecent * 3, $excludeCurrentUserMessage);
    }

    public function summaryBlock(AiConversation $conversation): string
    {
        $summary = data_get($conversation->context, 'summary');

        if (! is_string($summary) || trim($summary) === '') {
            return '';
        }

        return "\nResumo das mensagens anteriores:\n{$summary}\n";
    }

    private function totalChars(AiConversation $conversation): int
    {
        return (int) $conversation->messages()->sum(DB::raw('LENGTH(content)'));
    }
}
