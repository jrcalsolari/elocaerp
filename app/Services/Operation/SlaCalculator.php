<?php

namespace App\Services\Operation;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\SlaPolicy;
use App\Models\TicketDetail;
use Carbon\CarbonInterface;

class SlaCalculator
{
    public function __construct(
        private readonly BranchAttendanceCalendar $calendar,
    ) {}

    public function resolvePolicy(?string $policyId = null): SlaPolicy
    {
        if ($policyId) {
            $policy = SlaPolicy::query()->find($policyId);
            if ($policy) {
                return $policy;
            }
        }

        return SlaPolicy::query()->where('is_default', true)->first()
            ?? SlaPolicy::query()->first()
            ?? $this->ensureDefaultPolicy();
    }

    public function applyDueDates(CommercialDocument $ticket, TicketDetail $details, Branch $branch): TicketDetail
    {
        $policy = $this->resolvePolicy($details->sla_policy_id);
        $priority = $details->priority instanceof TicketPriority
            ? $details->priority->value
            : (string) $details->priority;

        $targets = $policy->targets ?? SlaPolicy::defaultTargets();
        $target = $targets[$priority] ?? $targets['medium'] ?? ['first_response_minutes' => 480, 'resolution_minutes' => 2880];

        $openedAt = $ticket->created_at ?? now();
        $useBusiness = (bool) $policy->use_business_hours;

        $details->sla_policy_id = $policy->id;
        $details->first_response_due_at = $this->calendar->addBusinessMinutes(
            $branch,
            $openedAt,
            (int) ($target['first_response_minutes'] ?? 480),
            $useBusiness,
        );
        $details->resolution_due_at = $this->calendar->addBusinessMinutes(
            $branch,
            $openedAt,
            (int) ($target['resolution_minutes'] ?? 2880),
            $useBusiness,
        );

        return $details;
    }

    /**
     * @return 'on_track'|'at_risk'|'breached'|'paused'|'met'
     */
    public function firstResponseState(CommercialDocument $ticket, TicketDetail $details, Branch $branch): string
    {
        if ($details->first_responded_at) {
            if ($details->first_response_due_at && $details->first_responded_at->gt($details->first_response_due_at)) {
                return 'breached';
            }

            return 'met';
        }

        if (! $details->first_response_due_at) {
            return 'on_track';
        }

        $now = now();
        if ($now->gt($details->first_response_due_at)) {
            return 'breached';
        }

        $policy = $this->resolvePolicy($details->sla_policy_id);
        $remaining = $this->calendar->businessMinutesBetween(
            $branch,
            $now,
            $details->first_response_due_at,
            (bool) $policy->use_business_hours,
        );
        $total = $this->calendar->businessMinutesBetween(
            $branch,
            $ticket->created_at ?? $now,
            $details->first_response_due_at,
            (bool) $policy->use_business_hours,
        );

        if ($total > 0 && $remaining / $total <= 0.2) {
            return 'at_risk';
        }

        if ($policy->use_business_hours && ! $this->calendar->isWithinBusinessHours($branch, $now)) {
            return 'paused';
        }

        return 'on_track';
    }

    /**
     * @return 'on_track'|'at_risk'|'breached'|'paused'|'met'
     */
    public function resolutionState(CommercialDocument $ticket, TicketDetail $details, Branch $branch): string
    {
        if ($details->resolved_at) {
            return 'met';
        }

        if (! $details->resolution_due_at) {
            return 'on_track';
        }

        $now = now();
        if ($now->gt($details->resolution_due_at)) {
            return 'breached';
        }

        $policy = $this->resolvePolicy($details->sla_policy_id);
        $status = TicketStatus::tryFrom((string) $ticket->status);

        if ($policy->pause_on_waiting && $status === TicketStatus::Waiting) {
            return 'paused';
        }

        $remaining = $this->calendar->businessMinutesBetween(
            $branch,
            $now,
            $details->resolution_due_at,
            (bool) $policy->use_business_hours,
        );
        $total = $this->calendar->businessMinutesBetween(
            $branch,
            $ticket->created_at ?? $now,
            $details->resolution_due_at,
            (bool) $policy->use_business_hours,
        );

        if ($total > 0 && $remaining / $total <= 0.2) {
            return 'at_risk';
        }

        return 'on_track';
    }

    /**
     * Pior estado entre 1ª resposta e resolução (para widgets e badges de lista).
     *
     * @return 'on_track'|'at_risk'|'breached'|'paused'|'met'
     */
    public function aggregateState(CommercialDocument $ticket, TicketDetail $details, Branch $branch): string
    {
        $priority = [
            'breached' => 4,
            'at_risk' => 3,
            'paused' => 2,
            'on_track' => 1,
            'met' => 0,
        ];

        $worst = 'met';
        foreach ([
            $this->firstResponseState($ticket, $details, $branch),
            $this->resolutionState($ticket, $details, $branch),
        ] as $state) {
            if (($priority[$state] ?? 0) > ($priority[$worst] ?? 0)) {
                $worst = $state;
            }
        }

        return $worst;
    }

    /**
     * Minutos em atraso (úteis quando aplicável) em relação ao pior SLA vencido.
     */
    public function overdueMinutes(CommercialDocument $ticket, TicketDetail $details, Branch $branch): ?int
    {
        $now = now();
        $policy = $this->resolvePolicy($details->sla_policy_id);
        $useBusiness = (bool) $policy->use_business_hours;
        $overdue = null;

        if (! $details->first_responded_at && $details->first_response_due_at && $now->gt($details->first_response_due_at)) {
            $overdue = max(
                $overdue ?? 0,
                $this->calendar->businessMinutesBetween($branch, $details->first_response_due_at, $now, $useBusiness),
            );
        }

        if (! $details->resolved_at && $details->resolution_due_at && $now->gt($details->resolution_due_at)) {
            $overdue = max(
                $overdue ?? 0,
                $this->calendar->businessMinutesBetween($branch, $details->resolution_due_at, $now, $useBusiness),
            );
        }

        return ($overdue ?? 0) > 0 ? $overdue : null;
    }

    /**
     * Minutos restantes até o próximo vencimento de SLA (para chamados em risco).
     */
    public function minutesUntilBreach(CommercialDocument $ticket, TicketDetail $details, Branch $branch): ?int
    {
        $now = now();
        $policy = $this->resolvePolicy($details->sla_policy_id);
        $useBusiness = (bool) $policy->use_business_hours;
        $remaining = null;

        if (! $details->first_responded_at && $details->first_response_due_at && $now->lt($details->first_response_due_at)) {
            $remaining = min(
                $remaining ?? PHP_INT_MAX,
                $this->calendar->businessMinutesBetween($branch, $now, $details->first_response_due_at, $useBusiness),
            );
        }

        if (! $details->resolved_at && $details->resolution_due_at && $now->lt($details->resolution_due_at)) {
            $remaining = min(
                $remaining ?? PHP_INT_MAX,
                $this->calendar->businessMinutesBetween($branch, $now, $details->resolution_due_at, $useBusiness),
            );
        }

        return $remaining !== null && $remaining !== PHP_INT_MAX ? $remaining : null;
    }

    public function ensureDefaultPolicy(): SlaPolicy
    {
        return SlaPolicy::query()->firstOrCreate(
            ['is_default' => true],
            [
                'name' => 'Padrão',
                'pause_on_waiting' => true,
                'use_business_hours' => true,
                'targets' => SlaPolicy::defaultTargets(),
            ],
        );
    }

    /**
     * Preview due dates for form (before save).
     *
     * @return array{first_response_due_at: string|null, resolution_due_at: string|null}
     */
    public function previewDueDates(Branch $branch, TicketPriority $priority, ?CarbonInterface $from = null): array
    {
        $policy = $this->resolvePolicy();
        $targets = $policy->targets ?? SlaPolicy::defaultTargets();
        $target = $targets[$priority->value] ?? $targets['medium'];
        $from = $from ?? now();
        $useBusiness = (bool) $policy->use_business_hours;

        return [
            'first_response_due_at' => $this->calendar->addBusinessMinutes(
                $branch,
                $from,
                (int) ($target['first_response_minutes'] ?? 480),
                $useBusiness,
            )->toIso8601String(),
            'resolution_due_at' => $this->calendar->addBusinessMinutes(
                $branch,
                $from,
                (int) ($target['resolution_minutes'] ?? 2880),
                $useBusiness,
            )->toIso8601String(),
        ];
    }
}
