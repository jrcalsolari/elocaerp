<?php

namespace App\Services\Fiscal;

use App\Enums\CommercialDocumentType;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Support\Fiscal\BillingCycleBillability;
use App\Support\Fiscal\BillingCycleSchedule;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

class BillingRecurringService
{
    public function __construct(
        private readonly BillingCycleGeneratorService $cycleGenerator,
        private readonly BillingService $billingService,
    ) {}

    /**
     * @return array{cycles_created: int, invoices_generated: int, errors: list<string>}
     */
    public function process(?CarbonInterface $today = null): array
    {
        $today ??= now()->startOfDay();

        $stats = [
            'cycles_created' => 0,
            'invoices_generated' => 0,
            'errors' => [],
        ];

        $documents = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereNotIn('status', ['cancelled', 'completed', 'reversed'])
            ->where(function ($query) {
                $query->whereNotNull('metadata->billing_next_due_date')
                    ->orWhereHas('billingCycles');
            })
            ->get();

        foreach ($documents as $document) {
            try {
                $stats['cycles_created'] += $this->ensureUpcomingCycles($document);
            } catch (\Throwable $exception) {
                $stats['errors'][] = "Locação {$document->number}: {$exception->getMessage()}";
                report($exception);
            }
        }

        $pendingCycles = BillingCycle::query()
            ->where('status', 'pending')
            ->whereNotNull('due_date')
            ->with('document:id,number,metadata,type,status')
            ->get();

        foreach ($pendingCycles as $cycle) {
            $document = $cycle->document;

            if (! $document || $document->type !== CommercialDocumentType::Rental) {
                continue;
            }

            $metadata = BillingCycleSchedule::resolveMetadata($document->metadata ?? []);

            if (! BillingCycleSchedule::shouldGenerateInvoice($cycle, $metadata, $today)) {
                continue;
            }

            if (! BillingCycleBillability::isBillable($cycle)) {
                continue;
            }

            try {
                $this->billingService->generateFromCycle($cycle);
                $stats['invoices_generated']++;
            } catch (\Throwable $exception) {
                $stats['errors'][] = "Ciclo {$cycle->cycle_number} ({$document->number}): {$exception->getMessage()}";
                Log::warning('billing.recurring.invoice_failed', [
                    'cycle_id' => $cycle->id,
                    'document_id' => $document->id,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        return $stats;
    }

    public function ensureUpcomingCycles(CommercialDocument $document): int
    {
        $metadata = BillingCycleSchedule::resolveMetadata($document->metadata ?? []);
        $existingCount = $document->billingCycles()->count();

        if ($existingCount === 0) {
            $created = $this->cycleGenerator->generateFromRentalMetadata($document, $document->metadata ?? []);

            return count($created);
        }

        $hasOpenPending = $document->billingCycles()
            ->where('status', 'pending')
            ->whereDate('due_date', '>=', now()->toDateString())
            ->exists();

        if ($hasOpenPending || ! BillingCycleSchedule::canCreateAnotherCycle($document, $metadata, $existingCount)) {
            return 0;
        }

        $next = $this->cycleGenerator->appendNextCycle($document);

        return $next ? 1 : 0;
    }
}
