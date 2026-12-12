<?php

namespace App\Support\Fiscal;

use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class BillingCycleSchedule
{
    /**
     * @param  array<string, mixed>|null  $metadata
     * @return array<string, mixed>
     */
    public static function resolveMetadata(?array $metadata): array
    {
        $metadata ??= [];

        return [
            'billing_frequency' => (string) ($metadata['billing_frequency'] ?? '1 month'),
            'billing_repeat_mode' => (string) ($metadata['billing_repeat_mode'] ?? 'forever'),
            'billing_repeat_count' => max(1, (int) ($metadata['billing_repeat_count'] ?? 1)),
            'billing_repeat_until' => $metadata['billing_repeat_until'] ?? null,
            'invoice_generate_days_before' => max(0, (int) ($metadata['invoice_generate_days_before'] ?? 0)),
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function invoiceGenerateDate(BillingCycle $cycle, array $metadata): CarbonInterface
    {
        $daysBefore = max(0, (int) ($metadata['invoice_generate_days_before'] ?? 0));
        $dueDate = Carbon::parse($cycle->due_date)->startOfDay();

        return $dueDate->copy()->subDays($daysBefore);
    }

    public static function shouldGenerateInvoice(BillingCycle $cycle, array $metadata, ?CarbonInterface $today = null): bool
    {
        if ($cycle->status !== 'pending' || ! $cycle->due_date) {
            return false;
        }

        $today ??= now()->startOfDay();

        return $today->gte(self::invoiceGenerateDate($cycle, $metadata));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function canCreateAnotherCycle(CommercialDocument $document, array $metadata, int $existingCount): bool
    {
        if (empty($metadata['billing_next_due_date']) && $existingCount === 0) {
            return false;
        }

        return match ($metadata['billing_repeat_mode']) {
            'count' => $existingCount < (int) $metadata['billing_repeat_count'],
            'until_date' => $metadata['billing_repeat_until']
                ? Carbon::parse($metadata['billing_repeat_until'])->startOfDay()->gte(now()->startOfDay())
                : false,
            default => true,
        };
    }

    public static function advanceDueDate(CarbonInterface $due, string $frequency): CarbonInterface
    {
        $cursor = Carbon::instance($due);

        return match ($frequency) {
            '1 day' => $cursor->addDay(),
            '7 days' => $cursor->addDays(7),
            '15 days' => $cursor->addDays(15),
            '20 days' => $cursor->addDays(20),
            '2 months' => $cursor->addMonths(2),
            '3 months' => $cursor->addMonths(3),
            '6 months' => $cursor->addMonths(6),
            '1 year' => $cursor->addYear(),
            default => $cursor->addMonth(),
        };
    }
}
