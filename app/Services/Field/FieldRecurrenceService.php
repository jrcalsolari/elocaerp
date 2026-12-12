<?php

namespace App\Services\Field;

use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldRecurrence;
use App\Models\Partner;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FieldRecurrenceService
{
    public function __construct(private readonly FieldVisitService $visitService) {}

    public function processDue(Carbon $onDate): int
    {
        $count = 0;

        FieldRecurrence::query()
            ->whereNull('archived_at')
            ->whereNotNull('next_run_on')
            ->whereDate('next_run_on', '<=', $onDate->toDateString())
            ->each(function (FieldRecurrence $recurrence) use (&$count) {
                DB::transaction(function () use ($recurrence, &$count) {
                    if (! $this->spawnVisit($recurrence)) {
                        Log::warning('field.recurrence.spawn_failed', [
                            'recurrence_id' => $recurrence->id,
                            'partner_id' => $recurrence->partner_id,
                        ]);

                        return;
                    }

                    $count++;
                    $recurrence->update([
                        'next_run_on' => $this->nextRunDate($recurrence),
                    ]);
                });
            });

        return $count;
    }

    private function spawnVisit(FieldRecurrence $recurrence): bool
    {
        $partner = $recurrence->partner_id
            ? Partner::query()->find($recurrence->partner_id)
            : null;

        if ($partner === null) {
            return false;
        }

        $branchId = Branch::query()->where('active', true)->value('id');

        if ($branchId === null) {
            return false;
        }

        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-REC-'.now()->format('YmdHis'),
            'branch_id' => $branchId,
            'issue_date' => now()->toDateString(),
            'field_activity_type_id' => $recurrence->field_activity_type_id,
        ]);
        $document->attachParty($partner->id, 'customer');

        $this->visitService->create($document, [
            'field_activity_type_id' => $recurrence->field_activity_type_id,
            'scheduled_at' => now(),
        ]);

        return true;
    }

    private function nextRunDate(FieldRecurrence $recurrence): ?Carbon
    {
        $rule = $recurrence->rule ?? [];
        $intervalDays = (int) ($rule['interval_days'] ?? 30);
        if ($intervalDays < 1) {
            $intervalDays = 30;
        }

        return ($recurrence->next_run_on ?? now())->copy()->addDays($intervalDays);
    }
}
