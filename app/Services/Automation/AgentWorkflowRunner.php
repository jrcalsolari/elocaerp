<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Enums\AutomationSkipReason;
use App\Jobs\Automation\ExecuteAgentWorkflowJob;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\AgentRun;
use App\Models\AutomationConnectionAction;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Services\Automation\Connections\AutomationConnectionHttpClient;
use App\Support\Automation\FlowAssertionEvaluator;
use App\Support\Automation\FlowContext;
use App\Support\Automation\FlowGraphWalker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

final class AgentWorkflowRunner
{
    private const MAX_SUBFLOW_DEPTH = 10;

    public function __construct(
        private readonly AgentAutomationFilter $filter,
        private readonly AutomationAgentExecutor $agentExecutor,
        private readonly AutomationConnectionHttpClient $httpClient,
        private readonly AutomationFlowNotificationService $flowNotifications,
        private readonly AutomationAgentObserveDeliveryService $observeDelivery,
        private readonly AutomationAuditRecorder $auditRecorder,
    ) {}

    /**
     * @param  array<string, mixed>  $jobContext
     */
    public function dispatch(
        AgentAutomation $automation,
        string $triggerKind,
        ?CommercialDocument $document = null,
        array $jobContext = [],
        ?FinancialTitle $financialTitle = null,
        ?FiscalDocument $fiscalDocument = null,
    ): ?AgentRun {
        if (! $automation->enabled && $triggerKind !== 'manual') {
            $this->auditRecorder->recordSkipped(
                $automation,
                $triggerKind,
                AutomationSkipReason::FlowDisabled,
                $document,
                $financialTitle,
                fiscalDocument: $fiscalDocument,
            );

            return null;
        }

        $flowContextPayload = is_array($jobContext['flow_context'] ?? null) ? $jobContext['flow_context'] : [];
        $flowContext = new FlowContext($flowContextPayload);
        $graph = is_array($automation->flow_graph) ? $automation->flow_graph : [];
        $conditionPasses = $this->filter->passes($automation, $document, $financialTitle, $flowContext);
        $flowSteps = FlowGraphWalker::stepsForCondition($graph, $conditionPasses);

        if (! $conditionPasses && $flowSteps === []) {
            $this->auditRecorder->recordSkipped(
                $automation,
                $triggerKind,
                AutomationSkipReason::ConditionNotMet,
                $document,
                $financialTitle,
                [
                    'condition_passed' => false,
                    'flow_branch' => 'no',
                ],
                fiscalDocument: $fiscalDocument,
            );

            return null;
        }

        if ($conditionPasses && $flowSteps === []) {
            $this->auditRecorder->recordSkipped(
                $automation,
                $triggerKind,
                AutomationSkipReason::NoActionableSteps,
                $document,
                $financialTitle,
                [
                    'condition_passed' => true,
                    'flow_branch' => 'yes',
                ],
                fiscalDocument: $fiscalDocument,
            );

            return null;
        }

        $idempotencyKey = $this->idempotencyKey($automation, $triggerKind, $document, $financialTitle, $jobContext, $fiscalDocument);

        if ($idempotencyKey !== null) {
            $exists = AgentRun::query()
                ->where('agent_automation_id', $automation->id)
                ->where('idempotency_key', $idempotencyKey)
                ->whereIn('status', ['completed', 'running'])
                ->exists();

            if ($exists) {
                $this->auditRecorder->recordSkipped(
                    $automation,
                    $triggerKind,
                    AutomationSkipReason::DuplicateIdempotency,
                    $document,
                    $financialTitle,
                    ['condition_passed' => $conditionPasses],
                    $idempotencyKey,
                    fiscalDocument: $fiscalDocument,
                );

                return null;
            }
        }

        $parentRunId = $jobContext['parent_run_id'] ?? null;
        $rootRunId = $jobContext['root_run_id'] ?? $parentRunId;
        $depth = (int) ($jobContext['invoke_depth'] ?? 0);

        $run = AgentRun::query()->create([
            'agent_id' => null,
            'agent_automation_id' => $automation->id,
            'parent_run_id' => $parentRunId,
            'root_run_id' => $rootRunId,
            'invoke_depth' => $depth,
            'invoked_by_node_id' => $jobContext['invoked_by_node_id'] ?? null,
            'trigger_kind' => $triggerKind,
            'subject_type' => $this->runSubjectType($financialTitle, $fiscalDocument, $document),
            'subject_id' => $this->runSubjectId($financialTitle, $fiscalDocument, $document),
            'idempotency_key' => $idempotencyKey,
            'status' => 'running',
            'started_at' => now(),
        ]);

        if ($rootRunId === null) {
            $run->update(['root_run_id' => $run->id]);
        }

        $steps = [];
        $summaryParts = [];

        try {
            foreach ($flowSteps as $node) {
                $type = (string) ($node['type'] ?? '');

                if ($type === 'agent') {
                    $agentId = (string) ($node['agent_id'] ?? $automation->agent_id ?? '');
                    if ($agentId === '') {
                        $steps[] = 'Bloco agente sem cargo selecionado — ignorado.';

                        continue;
                    }

                    $agent = Agent::query()->find($agentId);
                    if ($agent === null) {
                        $steps[] = 'Cargo não encontrado no fluxo.';

                        continue;
                    }

                    if ($agent->paused_by_failures) {
                        $steps[] = 'Cargo pausado após falhas repetidas.';

                        continue;
                    }

                    if ($run->agent_id === null) {
                        $run->update(['agent_id' => $agent->id]);
                    }

                    $result = $this->agentExecutor->execute(
                        $agent,
                        $document,
                        $financialTitle,
                        fiscalDocument: $fiscalDocument,
                        agentRunId: (string) $run->id,
                    );
                    $summaryParts[] = $result['summary'];
                    foreach ($result['steps'] as $line) {
                        $steps[] = $line;
                    }

                    $this->observeDelivery->deliverIfConfigured($agent, $result['summary']);

                    continue;
                }

                if ($type === 'connection') {
                    $steps[] = $this->runConnectionStep($node, $document, $flowContext);

                    continue;
                }

                if ($type === 'notify' && is_array($node['notify'] ?? null)) {
                    $notifyAgent = $run->agent_id
                        ? Agent::query()->find($run->agent_id)
                        : $automation->agent;

                    if ($notifyAgent !== null) {
                        $steps[] = $this->flowNotifications->dispatchFromFlowNode(
                            $notifyAgent,
                            $node['notify'],
                            $document,
                            $financialTitle,
                        );
                    }

                    continue;
                }

                if ($type === 'flow') {
                    $steps[] = $this->dispatchSubFlow(
                        $node,
                        $automation,
                        $document,
                        $financialTitle,
                        $fiscalDocument,
                        $triggerKind,
                        $run,
                        $jobContext,
                    );
                }
            }

            $run->update([
                'status' => 'completed',
                'summary' => $summaryParts !== [] ? implode(' ', $summaryParts) : 'Fluxo concluído.',
                'steps_log' => $steps,
                'context' => $flowContext->sanitizedForPersistence(),
                'finished_at' => now(),
            ]);

            $automation->update(['last_run_at' => now()]);
        } catch (Throwable $exception) {
            $run->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'steps_log' => $steps,
                'context' => $flowContext->sanitizedForPersistence(),
                'finished_at' => now(),
                'idempotency_key' => null,
            ]);
        }

        return $run->fresh();
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function runConnectionStep(array $node, ?CommercialDocument $document, FlowContext $flowContext): string
    {
        $actionId = (string) ($node['connection_action_id'] ?? '');
        if ($actionId === '' || $document === null) {
            return 'Conexão ignorada (sem ação ou documento).';
        }

        $action = AutomationConnectionAction::query()->with(['connection', 'fieldMaps'])->find($actionId);
        if ($action === null) {
            return 'Ação de conexão não encontrada.';
        }

        $result = $this->httpClient->call($action, $document, $flowContext, "action:{$actionId}");
        $flowContext->mergeApiResult($actionId, $result);

        if (is_array($node['capture'] ?? null)) {
            foreach ($node['capture'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $alias = (string) ($row['alias'] ?? '');
                $path = (string) ($row['path'] ?? '');
                if ($alias === '' || $path === '') {
                    continue;
                }
                $body = is_array($result['body'] ?? null) ? $result['body'] : [];
                $flowContext->set("capture.{$alias}", data_get($body, $path));
            }
        }

        $criteria = is_array($node['success_criteria'] ?? null) ? $node['success_criteria'] : [];
        if ($criteria !== [] && ! FlowAssertionEvaluator::passes($criteria, is_array($result['body'] ?? null) ? $result['body'] : [])) {
            throw new \RuntimeException('A resposta da API não atendeu aos critérios de sucesso.');
        }

        if (filled($result['error'] ?? null)) {
            return (string) $result['error'];
        }

        $number = $document->number ?? $document->id;

        return "API {$action->connection?->name} ({$action->name}) para documento {$number}.";
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, mixed>  $jobContext
     */
    private function dispatchSubFlow(
        array $node,
        AgentAutomation $parentAutomation,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        ?FiscalDocument $fiscalDocument,
        string $triggerKind,
        AgentRun $parentRun,
        array $jobContext,
    ): string {
        $targetId = (string) ($node['target_flow_id'] ?? '');
        if ($targetId === '') {
            return 'Subfluxo sem destino.';
        }

        $depth = (int) ($jobContext['invoke_depth'] ?? 0) + 1;
        if ($depth > config('automation.max_subflow_depth', self::MAX_SUBFLOW_DEPTH)) {
            return 'Profundidade máxima de subfluxos atingida.';
        }

        $visited = $jobContext['visited_flow_ids'] ?? [];
        if (! is_array($visited)) {
            $visited = [];
        }

        if (in_array($targetId, $visited, true) || $targetId === $parentAutomation->id) {
            return 'Subfluxo não enfileirado (ciclo detectado).';
        }

        $visited[] = (string) $parentAutomation->id;

        ExecuteAgentWorkflowJob::dispatch(
            $targetId,
            $triggerKind,
            $document !== null ? (string) $document->id : null,
            [
                'parent_run_id' => $parentRun->id,
                'root_run_id' => $parentRun->root_run_id ?? $parentRun->id,
                'invoke_depth' => $depth,
                'invoked_by_node_id' => (string) ($node['id'] ?? ''),
                'visited_flow_ids' => $visited,
                'flow_context' => $jobContext['flow_context'] ?? [],
            ],
            $financialTitle !== null ? (string) $financialTitle->id : null,
            fiscalDocumentId: $fiscalDocument !== null ? (string) $fiscalDocument->id : null,
        );

        return "Subfluxo {$targetId} enfileirado.";
    }

    /**
     * @param  array<string, mixed>  $jobContext
     */
    private function idempotencyKey(
        AgentAutomation $automation,
        string $triggerKind,
        ?CommercialDocument $document,
        ?FinancialTitle $financialTitle,
        array $jobContext,
        ?FiscalDocument $fiscalDocument = null,
    ): ?string {
        $parentSuffix = isset($jobContext['parent_run_id']) ? ':p:'.$jobContext['parent_run_id'] : '';

        $manualSuffix = $this->manualSuffix($jobContext);

        if ($financialTitle !== null) {
            $revision = $financialTitle->updated_at?->timestamp ?? 0;
            $bucket = (int) floor(Carbon::now()->timestamp / 60);

            return Str::limit("{$automation->id}:ft:{$financialTitle->id}:{$revision}:{$bucket}{$manualSuffix}{$parentSuffix}", 191, '');
        }

        if ($fiscalDocument !== null) {
            $revision = $fiscalDocument->updated_at?->timestamp ?? 0;

            return Str::limit("{$automation->id}:fd:{$fiscalDocument->id}:{$revision}:{$triggerKind}{$manualSuffix}{$parentSuffix}", 191, '');
        }

        if ($document !== null) {
            $revision = $document->updated_at?->timestamp ?? 0;

            return Str::limit("{$automation->id}:{$document->id}:{$revision}:{$triggerKind}{$manualSuffix}{$parentSuffix}", 191, '');
        }

        if ($triggerKind === 'interval') {
            $bucket = (int) floor(Carbon::now()->timestamp / 60);

            return Str::limit("{$automation->id}:interval:{$bucket}{$parentSuffix}", 191, '');
        }

        if (isset($jobContext['schedule_key'])) {
            return Str::limit("{$automation->id}:{$jobContext['schedule_key']}{$parentSuffix}", 191, '');
        }

        if (isset($jobContext['daily_key'])) {
            return Str::limit("{$automation->id}:daily:{$jobContext['daily_key']}{$parentSuffix}", 191, '');
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $jobContext
     */
    private function manualSuffix(array $jobContext): string
    {
        $key = $jobContext['schedule_key'] ?? null;

        if (! is_string($key) || ! str_starts_with($key, 'manual:')) {
            return '';
        }

        return ':'.$key;
    }

    private function runSubjectType(
        ?FinancialTitle $financialTitle,
        ?FiscalDocument $fiscalDocument,
        ?CommercialDocument $document,
    ): ?string {
        if ($financialTitle !== null) {
            return FinancialTitle::class;
        }

        if ($fiscalDocument !== null) {
            return FiscalDocument::class;
        }

        if ($document !== null) {
            return CommercialDocument::class;
        }

        return null;
    }

    private function runSubjectId(
        ?FinancialTitle $financialTitle,
        ?FiscalDocument $fiscalDocument,
        ?CommercialDocument $document,
    ): ?string {
        return $financialTitle?->id ?? $fiscalDocument?->id ?? $document?->id;
    }
}
