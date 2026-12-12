<?php

namespace App\Services\Fiscal;

use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Support\Fiscal\BillingCycleSchedule;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class BillingCycleGeneratorService
{
    /**
     * Gera ciclos de faturamento para um documento comercial de locação (RN-FAT-28).
     *
     * @return list<BillingCycle>
     */
    public function generate(CommercialDocument $document, string $frequency = 'monthly'): array
    {
        if (! $document->start_date || ! $document->end_date) {
            return [];
        }

        $existing = $document->billingCycles()->count();
        if ($existing > 0) {
            return $document->billingCycles()->orderBy('cycle_number')->get()->all();
        }

        $start = Carbon::parse($document->start_date);
        $end = Carbon::parse($document->end_date);
        $totalDays = max(1, $start->diffInDays($end));
        $dailyRate = (float) $document->subtotal / $totalDays;

        $cycles = [];
        $cycleNumber = 1;
        $cursor = $start->copy();

        while ($cursor->lt($end)) {
            $periodEnd = match ($frequency) {
                'weekly' => $cursor->copy()->addWeek()->min($end),
                default => $cursor->copy()->addMonth()->min($end),
            };

            $days = max(1, $cursor->diffInDays($periodEnd));
            $amount = round($dailyRate * $days, 2);

            $cycles[] = BillingCycle::query()->create([
                'commercial_document_id' => $document->id,
                'cycle_number' => $cycleNumber,
                'period_start' => $cursor->copy(),
                'period_end' => $periodEnd,
                'due_date' => $periodEnd->copy()->addDays(10),
                'amount' => $amount,
                'status' => 'pending',
            ]);

            $cursor = $periodEnd->copy();
            $cycleNumber++;
        }

        return $cycles;
    }

    /**
     * Gera ciclos a partir da configuração de faturamento da locação (paridade GestãoClick).
     *
     * @param  array<string, mixed>  $metadata
     * @return list<BillingCycle>
     */
    public function generateFromRentalMetadata(CommercialDocument $document, array $metadata): array
    {
        $nextDue = $metadata['billing_next_due_date'] ?? null;

        if (! $nextDue) {
            return [];
        }

        $existing = $document->billingCycles()->count();
        if ($existing > 0) {
            return $document->billingCycles()->orderBy('cycle_number')->get()->all();
        }

        $frequency = (string) ($metadata['billing_frequency'] ?? '1 month');
        $repeatMode = (string) ($metadata['billing_repeat_mode'] ?? 'forever');
        $repeatCount = max(1, (int) ($metadata['billing_repeat_count'] ?? 1));
        $repeatUntil = $metadata['billing_repeat_until'] ?? null;
        $amount = (float) $document->total;

        $cycleCount = match ($repeatMode) {
            'count' => $repeatCount,
            'until_date' => $this->countCyclesUntilDate($nextDue, $repeatUntil, $frequency),
            default => 1,
        };

        $cycles = [];
        $dueCursor = Carbon::parse($nextDue)->startOfDay();
        $periodStart = $document->start_date
            ? Carbon::parse($document->start_date)->startOfDay()
            : $dueCursor->copy()->sub($this->frequencyInterval($frequency))->addDay();

        for ($cycleNumber = 1; $cycleNumber <= $cycleCount; $cycleNumber++) {
            $periodEnd = $dueCursor->copy()->subDay();
            if ($periodEnd->lt($periodStart)) {
                $periodEnd = $periodStart->copy();
            }

            $cycles[] = BillingCycle::query()->create([
                'commercial_document_id' => $document->id,
                'cycle_number' => $cycleNumber,
                'period_start' => $periodStart->copy(),
                'period_end' => $periodEnd,
                'due_date' => $dueCursor->copy(),
                'amount' => round($amount, 2),
                'status' => 'pending',
            ]);

            $periodStart = $dueCursor->copy();
            $dueCursor = $this->advanceDueDate($dueCursor, $frequency);

            if ($repeatMode === 'until_date' && $repeatUntil && $dueCursor->gt(Carbon::parse($repeatUntil))) {
                break;
            }
        }

        return $cycles;
    }

    /**
     * Cria o próximo ciclo recorrente após o último existente.
     */
    public function appendNextCycle(CommercialDocument $document): ?BillingCycle
    {
        $metadata = BillingCycleSchedule::resolveMetadata($document->metadata ?? []);
        $existingCount = $document->billingCycles()->count();

        if (! BillingCycleSchedule::canCreateAnotherCycle($document, $metadata, $existingCount)) {
            return null;
        }

        $lastCycle = $document->billingCycles()->orderByDesc('cycle_number')->first();

        if (! $lastCycle?->due_date) {
            return null;
        }

        $dueCursor = BillingCycleSchedule::advanceDueDate(
            Carbon::parse($lastCycle->due_date)->startOfDay(),
            $metadata['billing_frequency'],
        );

        if ($metadata['billing_repeat_mode'] === 'until_date' && $metadata['billing_repeat_until']) {
            if ($dueCursor->gt(Carbon::parse($metadata['billing_repeat_until'])->startOfDay())) {
                return null;
            }
        }

        $periodStart = Carbon::parse($lastCycle->due_date)->startOfDay();
        $periodEnd = $dueCursor->copy()->subDay();

        if ($periodEnd->lt($periodStart)) {
            $periodEnd = $periodStart->copy();
        }

        return BillingCycle::query()->create([
            'commercial_document_id' => $document->id,
            'cycle_number' => (int) $lastCycle->cycle_number + 1,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'due_date' => $dueCursor,
            'amount' => round((float) $document->total, 2),
            'status' => 'pending',
        ]);
    }

    private function countCyclesUntilDate(string $firstDue, ?string $until, string $frequency): int
    {
        if (! $until) {
            return 1;
        }

        $cursor = Carbon::parse($firstDue)->startOfDay();
        $end = Carbon::parse($until)->startOfDay();
        $count = 0;

        while ($cursor->lte($end) && $count < 120) {
            $count++;
            $cursor = $this->advanceDueDate($cursor, $frequency);
        }

        return max(1, $count);
    }

    private function advanceDueDate(CarbonInterface $due, string $frequency): CarbonInterface
    {
        return BillingCycleSchedule::advanceDueDate($due, $frequency);
    }

    private function frequencyInterval(string $frequency): \DateInterval
    {
        return match ($frequency) {
            '1 day' => new \DateInterval('P1D'),
            '7 days' => new \DateInterval('P7D'),
            '15 days' => new \DateInterval('P15D'),
            '20 days' => new \DateInterval('P20D'),
            '2 months' => new \DateInterval('P2M'),
            '3 months' => new \DateInterval('P3M'),
            '6 months' => new \DateInterval('P6M'),
            '1 year' => new \DateInterval('P1Y'),
            default => new \DateInterval('P1M'),
        };
    }
}
