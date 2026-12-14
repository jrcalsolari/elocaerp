<?php

namespace App\Ai\Support;

use App\Ai\Runtime\AgentKernel;
use App\Ai\Runtime\UnfulfilledAnnouncementGuard;
use App\Ai\Usage\AiUsageContext;
use App\Enums\AiUsageSource;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\AiPendingApprovalService;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Responses\AgentResponse;

class ScreenAgentRunner
{
    public function __construct(
        private readonly ScreenAgentRegistry $registry,
        private readonly AiPendingApprovalService $pendingApprovals,
        private readonly ConversationEntityStore $entityStore,
    ) {}

    /**
     * @param  Message[]  $history
     */
    public function run(
        string $agentKey,
        User $user,
        AiConversation $conversation,
        string $task,
        array $params,
        array $history,
    ): AgentResponse {
        $definition = $this->registry->get($agentKey);
        $context = $definition->buildContext($params, is_array($conversation->context) ? $conversation->context : []);
        $agent = $definition->makeAgent($user, $context, $history);
        $meta = ['conversation_id' => $conversation->id, 'user_id' => $user->id];

        /** Delegação mantém a origem de quem delegou (GIA, automação) e registra qual especialista respondeu. */
        return AiUsageContext::scope([
            'source' => AiUsageContext::source() ?? AiUsageSource::ScreenCopilot,
            'screen_key' => $agentKey,
            'delegated_agent' => $agentKey,
        ], function () use ($agent, $task, $meta, $definition, $user, $context, $history): AgentResponse {
            $response = app(AgentKernel::class)->prompt($agent, $task, AgentKernel::ROLE_SCREEN, $meta);

            return app(UnfulfilledAnnouncementGuard::class)->resolve(
                $response,
                fn (array $turnMessages) => $definition->makeAgent($user, $context, [...$history, ...$turnMessages]),
                $task,
                AgentKernel::ROLE_SCREEN,
                $meta,
            );
        });
    }

    public function persistResult(
        AiConversation $conversation,
        AgentResponse $response,
        AiAssistantContext $context,
        string $agentKey,
    ): void {
        $this->syncEntitiesFromResponse($conversation, $response);

        $ownContext = is_array($conversation->context) ? $conversation->context : [];
        $mergedContext = $this->entityStore->mergeConversationContext($ownContext, $context->toArray());

        // A conversa é de quem delegou (GIA, automação): leva as entidades e o agente delegado, mas mantém a
        // própria tela. Sem isso, depois de delegar a GIA passava a agir como se estivesse na tela do subagente.
        foreach (['route', 'search', 'tql'] as $screenKey) {
            if (array_key_exists($screenKey, $ownContext)) {
                $mergedContext[$screenKey] = $ownContext[$screenKey];
            }
        }

        $mergedContext['delegated_agent'] = $agentKey;

        $updates = ['context' => $mergedContext];

        if ($response->hasPendingApprovals()) {
            $existing = is_array($conversation->pending_approvals) ? $conversation->pending_approvals : [];
            $updates['pending_approvals'] = [
                ...$existing,
                ...$this->pendingApprovals->enrichPendingApprovals(
                    $response->pendingApprovals,
                    $mergedContext,
                    $context,
                    $agentKey,
                ),
            ];
        }

        $conversation->update($updates);
    }

    private function syncEntitiesFromResponse(AiConversation $conversation, AgentResponse $response): void
    {
        foreach ([...$response->toolResults, ...collect($response->steps)->flatMap(fn ($step) => $step->toolResults)->all()] as $toolResult) {
            $decoded = is_string($toolResult->result) ? json_decode($toolResult->result, true) : $toolResult->result;

            if (is_array($decoded)) {
                $this->entityStore->rememberFromToolResult($conversation, $decoded);
                $conversation->refresh();
            }
        }

        foreach ($response->toolResults as $toolResult) {
            if ($toolResult->name !== 'LookupPartnersTool') {
                continue;
            }

            $this->entityStore->rememberPartnerFromLookup($conversation, $toolResult->result);
            $conversation->refresh();
        }

        foreach ($response->steps as $step) {
            foreach ($step->toolResults as $toolResult) {
                if ($toolResult->name !== 'LookupPartnersTool') {
                    continue;
                }

                $this->entityStore->rememberPartnerFromLookup($conversation, $toolResult->result);
                $conversation->refresh();
            }
        }
    }
}
