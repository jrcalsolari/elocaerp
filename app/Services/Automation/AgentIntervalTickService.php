<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Enums\CommercialDocumentType;
use App\Jobs\Automation\ExecuteAgentWorkflowJob;
use App\Models\AgentAutomation;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Support\Automation\AgentScheduleEvaluator;
use App\Support\Automation\AutomationTriggerEventCatalog;
use App\Support\Automation\FlowGraphWalker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class AgentIntervalTickService
{
    private bool $preferSyncDispatch = false;

    public function __construct(
        private readonly AgentScheduleEvaluator $scheduleEvaluator,
        private readonly AgentAutomationFilter $automationFilter,
    ) {}

    public function runNow(AgentAutomation $automation): void
    {
        $automation->loadMissing('agent');
        $context = [
            'schedule_key' => 'manual:'.Str::uuid()->toString(),
        ];

        $previous = $this->preferSyncDispatch;
        $this->preferSyncDispatch = (bool) config('automation.sync_manual_runs', true);

        try {
            if ($this->dispatchSweepIfApplicable($automation, 'manual', $context)) {
                return;
            }

            $events = $automation->trigger_config['events'] ?? [];
            if (! is_array($events)) {
                $events = [];
            }

            if ($this->targetsPeriodicDocuments($events)) {
                $this->dispatchPendingDocuments($automation, $events, 'manual', $context);

                return;
            }

            $this->dispatchWorkflowJob(
                (string) $automation->id,
                'manual',
                null,
                $context,
            );
        } finally {
            $this->preferSyncDispatch = $previous;
        }
    }

    public function tick(): void
    {
        $now = now();

        AgentAutomation::query()
            ->with('agent')
            ->where('enabled', true)
            ->chunkById(50, function ($automations) use ($now): void {
                foreach ($automations as $automation) {
                    $this->handleAutomation($automation, $now);
                }
            });
    }

    private function handleAutomation(AgentAutomation $automation, Carbon $now): void
    {
        $evaluation = $this->scheduleEvaluator->evaluatePeriodic($automation, $now);

        if (! $evaluation['due']) {
            return;
        }

        if ($evaluation['kind'] === 'interval') {
            $this->handleIntervalTick($automation, $now);

            return;
        }

        $this->handleScheduledTick($automation, $now, (string) $evaluation['schedule_key']);
    }

    private function handleIntervalTick(AgentAutomation $automation, Carbon $now): void
    {
        $automation->update(['last_triggered_at' => $now]);
        $this->dispatchIntervalWork($automation);
    }

    private function handleScheduledTick(AgentAutomation $automation, Carbon $now, string $scheduleKey): void
    {
        $automation->update(['last_triggered_at' => $now]);

        if ($this->dispatchSweepIfApplicable($automation, 'schedule', [
            'schedule_key' => $scheduleKey,
            'daily_key' => $now->toDateString(),
        ])) {
            return;
        }

        $this->dispatchWorkflowJob(
            (string) $automation->id,
            'schedule',
            null,
            ['schedule_key' => $scheduleKey, 'daily_key' => $now->toDateString()],
        );
    }

    private function dispatchIntervalWork(AgentAutomation $automation): void
    {
        $events = $automation->trigger_config['events'] ?? [];

        if ($this->targetsPeriodicDocuments($events)) {
            $this->dispatchPendingDocuments($automation, $events);

            return;
        }

        if ($this->dispatchSweepIfApplicable($automation, 'interval')) {
            return;
        }

        $this->dispatchWorkflowJob((string) $automation->id, 'interval');
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function dispatchSweepIfApplicable(AgentAutomation $automation, string $triggerKind, array $context = []): bool
    {
        if ($this->shouldSweepFinancialTitles($automation)) {
            $this->dispatchFinancialTitles($automation, $triggerKind, $context);

            return true;
        }

        if ($this->shouldSweepEndingRentals($automation)) {
            $this->dispatchEndingRentals($automation, $triggerKind, $context);

            return true;
        }

        if ($this->shouldSweepUnassignedTickets($automation)) {
            $this->dispatchUnassignedTickets($automation, $triggerKind, $context);

            return true;
        }

        return false;
    }

    private function shouldSweepFinancialTitles(AgentAutomation $automation): bool
    {
        $filter = $automation->filter_config;

        if (! is_array($filter)) {
            return false;
        }

        if (($filter['mode'] ?? '') === 'tql' && ($filter['scope'] ?? '') === 'financial_title') {
            return true;
        }

        if (($filter['financial_overdue'] ?? false) === true) {
            return true;
        }

        return false;
    }

    private function shouldSweepEndingRentals(AgentAutomation $automation): bool
    {
        $filter = $automation->filter_config;

        if (! is_array($filter)) {
            return false;
        }

        return isset($filter['rental_ending_days']) && (int) $filter['rental_ending_days'] > 0;
    }

    private function shouldSweepUnassignedTickets(AgentAutomation $automation): bool
    {
        $filter = $automation->filter_config;

        if (! is_array($filter) || ($filter['unassigned_ticket'] ?? false) !== true) {
            return false;
        }

        $events = $automation->trigger_config['events'] ?? [];

        return ! $this->targetsPeriodicDocuments($events);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function dispatchUnassignedTickets(AgentAutomation $automation, string $triggerKind, array $context = []): void
    {
        $tickets = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->whereHas('ticketDetails', fn ($query) => $query->whereNull('assigned_to'))
            ->latest('updated_at')
            ->limit(25)
            ->get();

        if (! $this->automationNeedsPerDocumentJobs($automation)) {
            if ($this->automationFilter->passes($automation, null, null)) {
                $this->dispatchWorkflowJob((string) $automation->id, $triggerKind, null, $context);
            }

            return;
        }

        $eligible = $tickets->filter(
            fn (CommercialDocument $document) => $this->automationFilter->passes($automation, $document, null),
        );

        foreach ($eligible as $document) {
            $this->dispatchWorkflowJob(
                (string) $automation->id,
                $triggerKind,
                (string) $document->id,
                $context,
            );
        }

        if ($eligible->isEmpty() && $this->automationFilter->passes($automation, null, null)) {
            $this->dispatchWorkflowJob((string) $automation->id, $triggerKind, null, $context);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function dispatchEndingRentals(AgentAutomation $automation, string $triggerKind, array $context = []): void
    {
        $filter = $automation->filter_config;
        $days = is_array($filter) ? (int) ($filter['rental_ending_days'] ?? 3) : 3;
        $days = max(1, min(90, $days));
        $today = Carbon::today();

        $rentals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereNotNull('end_date')
            ->whereDate('end_date', '>=', $today)
            ->whereDate('end_date', '<=', $today->copy()->addDays($days))
            ->orderBy('end_date')
            ->limit(25)
            ->get();

        if (! $this->automationNeedsPerDocumentJobs($automation)) {
            if ($this->automationFilter->passes($automation, null, null)) {
                $this->dispatchWorkflowJob((string) $automation->id, $triggerKind, null, $context);
            }

            return;
        }

        $eligible = $rentals->filter(
            fn (CommercialDocument $document) => $this->automationFilter->passes($automation, $document, null),
        );

        foreach ($eligible as $document) {
            $this->dispatchWorkflowJob(
                (string) $automation->id,
                $triggerKind,
                (string) $document->id,
                $context,
            );
        }

        if ($eligible->isEmpty() && $this->automationFilter->passes($automation, null, null)) {
            $this->dispatchWorkflowJob((string) $automation->id, $triggerKind, null, $context);
        }
    }

    private function automationNeedsPerDocumentJobs(AgentAutomation $automation): bool
    {
        $filter = $automation->filter_config;

        if (is_array($filter) && isset($filter['rental_ending_days']) && (int) $filter['rental_ending_days'] > 0) {
            return true;
        }

        if (is_array($filter) && ($filter['unassigned_ticket'] ?? false) === true) {
            return true;
        }

        $graph = is_array($automation->flow_graph) ? $automation->flow_graph : [];
        foreach (FlowGraphWalker::stepsForCondition($graph, true) as $step) {
            if (in_array($step['type'] ?? '', ['notify', 'connection'], true)) {
                return true;
            }
        }

        foreach (FlowGraphWalker::stepsForCondition($graph, false) as $step) {
            if (in_array($step['type'] ?? '', ['notify', 'connection'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function dispatchFinancialTitles(AgentAutomation $automation, string $triggerKind, array $context = []): void
    {
        $today = Carbon::today();

        $titles = FinancialTitle::query()
            ->where('type', 'receivable')
            ->whereIn('status', ['open', 'partial'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(3))
            ->orderBy('due_date')
            ->limit(25)
            ->get();

        if (! $this->automationNeedsPerTitleJobs($automation)) {
            if ($this->automationFilter->passes($automation, null, null)) {
                $this->dispatchWorkflowJob((string) $automation->id, $triggerKind, null, $context);
            }

            return;
        }

        $eligible = $titles->filter(
            fn (FinancialTitle $title) => $this->automationFilter->passes($automation, null, $title),
        );

        foreach ($eligible as $title) {
            $this->dispatchWorkflowJob(
                (string) $automation->id,
                $triggerKind,
                null,
                $context,
                (string) $title->id,
            );
        }

        if ($eligible->isEmpty() && $this->automationFilter->passes($automation, null, null)) {
            $this->dispatchWorkflowJob((string) $automation->id, $triggerKind, null, $context);
        }
    }

    private function automationNeedsPerTitleJobs(AgentAutomation $automation): bool
    {
        $filter = $automation->filter_config;

        if (is_array($filter) && ($filter['financial_overdue'] ?? false) === true) {
            return true;
        }

        if (is_array($filter)
            && ($filter['mode'] ?? '') === 'tql'
            && ($filter['scope'] ?? '') === 'financial_title') {
            return true;
        }

        $graph = is_array($automation->flow_graph) ? $automation->flow_graph : [];
        foreach (FlowGraphWalker::stepsForCondition($graph, true) as $step) {
            if (in_array($step['type'] ?? '', ['notify', 'connection'], true)) {
                return true;
            }
        }

        foreach (FlowGraphWalker::stepsForCondition($graph, false) as $step) {
            if (in_array($step['type'] ?? '', ['notify', 'connection'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $events
     */
    private function targetsPeriodicDocuments(array $events): bool
    {
        foreach ($events as $event) {
            if (AutomationTriggerEventCatalog::isCommercialDocumentPeriodicEvent($event)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $events
     * @param  array<string, mixed>  $context
     */
    private function dispatchPendingDocuments(AgentAutomation $automation, array $events, string $triggerKind = 'interval', array $context = []): void
    {
        $types = [];
        foreach ($events as $event) {
            $scope = AutomationTriggerEventCatalog::scopeFromEvent($event);
            if ($scope !== null) {
                $type = AutomationTriggerEventCatalog::commercialDocumentTypeForScope($scope);
                if ($type !== null) {
                    $types[] = $type;

                    continue;
                }
            }
            if (str_contains($event, 'sale')) {
                $types[] = CommercialDocumentType::Sale;
            }
            if (str_contains($event, 'rental')) {
                $types[] = CommercialDocumentType::Rental;
            }
            if (str_contains($event, 'ticket')) {
                $types[] = CommercialDocumentType::Ticket;
            }
        }

        $types = array_unique($types, SORT_REGULAR);

        if ($types === []) {
            return;
        }

        $onlyTickets = count($types) === 1 && $types[0] === CommercialDocumentType::Ticket;

        $query = CommercialDocument::query()
            ->whereIn('type', $types)
            ->latest('updated_at')
            ->limit(25);

        if ($onlyTickets) {
            $query->whereHas('ticketDetails', fn ($q) => $q->whereNull('assigned_to'));
        }

        $query->get()->each(function (CommercialDocument $document) use ($automation, $triggerKind, $context): void {
            $hasCarrier = $document->parties()->where('role', 'carrier')->exists();
            if ($automation->agent?->catalog_key === 'conferente-vendas' && $hasCarrier) {
                return;
            }

            if (! $this->automationFilter->passes($automation, $document, null)) {
                return;
            }

            $this->dispatchWorkflowJob(
                (string) $automation->id,
                $triggerKind,
                (string) $document->id,
                $context,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function dispatchWorkflowJob(
        string $automationId,
        string $triggerKind,
        ?string $commercialDocumentId = null,
        array $context = [],
        ?string $financialTitleId = null,
        ?string $fiscalDocumentId = null,
    ): void {
        if ($this->preferSyncDispatch) {
            ExecuteAgentWorkflowJob::dispatchSync(
                $automationId,
                $triggerKind,
                $commercialDocumentId,
                $context,
                $financialTitleId,
                $fiscalDocumentId,
            );

            return;
        }

        ExecuteAgentWorkflowJob::dispatch(
            $automationId,
            $triggerKind,
            $commercialDocumentId,
            $context,
            $financialTitleId,
            $fiscalDocumentId,
        );
    }
}
