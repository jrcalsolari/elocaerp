<?php

namespace App\Services\Field;

use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use App\Models\SlaPolicy;
use App\Services\Operation\BranchAttendanceCalendar;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class FieldSlaService
{
    public function __construct(
        private readonly FieldModuleRegistry $modules,
        private readonly BranchAttendanceCalendar $calendar,
    ) {}

    public function applyToVisit(FieldVisit $visit, ?CommercialDocument $serviceOrder = null): FieldVisit
    {
        if (! $this->modules->isEnabled('sla')) {
            return $visit;
        }

        $serviceOrder ??= $visit->serviceOrder;
        if ($serviceOrder === null) {
            return $visit;
        }

        $policy = $this->resolvePolicy($serviceOrder);
        if ($policy === null) {
            return $visit;
        }

        $priority = (string) ($serviceOrder->priority ?? 'medium');
        $targets = $policy->field_targets[$priority] ?? $policy->field_targets['medium'] ?? null;
        if ($targets === null) {
            return $visit;
        }

        $base = Carbon::parse($visit->scheduled_at ?? now());
        $branch = $serviceOrder->branch;
        $useBusinessHours = (bool) $policy->use_business_hours && $branch instanceof Branch;

        $visit->sla_dispatch_due_at = $this->addMinutes($branch, $base, (int) $targets['dispatch_minutes'], $useBusinessHours);
        $visit->sla_on_site_due_at = $this->addMinutes($branch, $base, (int) $targets['on_site_minutes'], $useBusinessHours);
        $visit->saveQuietly();

        return $visit;
    }

    private function addMinutes(?Branch $branch, CarbonInterface $start, int $minutes, bool $useBusinessHours): CarbonInterface
    {
        if ($minutes <= 0) {
            return Carbon::parse($start);
        }

        if ($useBusinessHours && $branch !== null) {
            return Carbon::parse($this->calendar->addBusinessMinutes($branch, $start, $minutes, true));
        }

        return Carbon::parse($start)->addMinutes($minutes);
    }

    private function resolvePolicy(CommercialDocument $document): ?SlaPolicy
    {
        if ($document->sla_policy_id) {
            return SlaPolicy::query()->find($document->sla_policy_id);
        }

        return SlaPolicy::query()->where('is_default', true)->first();
    }

    public function isDispatchBreached(FieldVisit $visit, ?Carbon $at = null): bool
    {
        $at ??= now();

        return $visit->sla_dispatch_due_at !== null
            && $at->greaterThan($visit->sla_dispatch_due_at)
            && ! in_array($visit->status, ['completed', 'cancelled'], true);
    }
}
