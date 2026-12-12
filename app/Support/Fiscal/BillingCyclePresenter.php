<?php

namespace App\Support\Fiscal;

use App\Models\BillingCycle;

final class BillingCyclePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function forList(BillingCycle $cycle): array
    {
        $cycle->loadMissing([
            'document.branch',
            'document.salesChannel',
            'document.parties.partner',
            'financialTitle.fiscalDocument',
        ]);

        $document = $cycle->document;
        $metadata = BillingCycleSchedule::resolveMetadata($document?->metadata ?? []);
        $generateDate = $cycle->due_date
            ? BillingCycleSchedule::invoiceGenerateDate($cycle, $metadata)->toDateString()
            : null;

        $customerParty = $document?->parties->first();
        $financialTitle = $cycle->financialTitle;
        $fiscalDocument = $financialTitle?->fiscalDocument;

        return [
            'id' => $cycle->id,
            'commercial_document_id' => $cycle->commercial_document_id,
            'cycle_number' => $cycle->cycle_number,
            'period_start' => $cycle->period_start?->toDateString(),
            'period_end' => $cycle->period_end?->toDateString(),
            'due_date' => $cycle->due_date?->toDateString(),
            'generate_date' => $generateDate,
            'amount' => (float) $cycle->amount,
            'status' => $cycle->status,
            'billable' => BillingCycleBillability::isBillable($cycle),
            'blocking_reason' => BillingCycleBillability::blockingReason($cycle),
            'billing_frequency' => $metadata['billing_frequency'] ?? null,
            'created_at' => $cycle->created_at?->toIso8601String(),
            'updated_at' => $cycle->updated_at?->toIso8601String(),
            'document' => $document ? [
                'id' => $document->id,
                'number' => $document->number,
                'type' => $document->type instanceof \BackedEnum ? $document->type->value : $document->type,
                'status' => $document->status instanceof \BackedEnum ? $document->status->value : $document->status,
                'start_date' => $document->start_date?->toDateString(),
                'end_date' => $document->end_date?->toDateString(),
                'total' => (float) $document->total,
                'branch' => $document->branch ? [
                    'id' => $document->branch->id,
                    'name' => $document->branch->name,
                ] : null,
                'sales_channel' => $document->salesChannel ? [
                    'id' => $document->salesChannel->id,
                    'name' => $document->salesChannel->name,
                ] : null,
            ] : null,
            'customer' => $customerParty?->partner ? [
                'id' => $customerParty->partner->id,
                'name' => $customerParty->partner->name,
            ] : null,
            'financial_title' => $financialTitle ? [
                'id' => $financialTitle->id,
                'description' => $financialTitle->description,
                'status' => $financialTitle->status,
                'amount' => (float) $financialTitle->amount,
                'due_date' => $financialTitle->due_date?->toDateString(),
                'fiscal_document' => $fiscalDocument ? [
                    'id' => $fiscalDocument->id,
                    'type' => $fiscalDocument->type,
                    'number' => $fiscalDocument->number,
                    'status' => $fiscalDocument->status,
                ] : null,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forCalendar(BillingCycle $cycle): array
    {
        $presented = self::forList($cycle);

        return [
            'id' => $presented['id'],
            'cycle_number' => $presented['cycle_number'],
            'document_number' => $presented['document']['number'] ?? null,
            'document_id' => $presented['document']['id'] ?? null,
            'document_status' => $presented['document']['status'] ?? '',
            'customer_name' => $presented['customer']['name'] ?? null,
            'branch_name' => $presented['document']['branch']['name'] ?? null,
            'amount' => $presented['amount'],
            'status' => $presented['status'],
            'billable' => $presented['billable'],
            'blocking_reason' => $presented['blocking_reason'],
            'due_date' => $presented['due_date'],
            'generate_date' => $presented['generate_date'],
            'period_start' => $presented['period_start'],
            'period_end' => $presented['period_end'],
            'financial_title_id' => $presented['financial_title']['id'] ?? null,
            'fiscal_document_id' => $presented['financial_title']['fiscal_document']['id'] ?? null,
        ];
    }
}
