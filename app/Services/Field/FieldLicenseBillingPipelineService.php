<?php

namespace App\Services\Field;

use App\Models\FieldLicenseBillingEntry;
use Illuminate\Support\Carbon;

class FieldLicenseBillingPipelineService
{
    public function __construct(
        private readonly FieldLicenseBillingFinancialService $financial,
        private readonly FieldLicenseBillingFiscalService $fiscal,
    ) {}

    public function processEntry(
        FieldLicenseBillingEntry $entry,
        bool $financialTitle = true,
        bool $nfseDraft = true,
        bool $nfseTransmit = false,
    ): FieldLicenseBillingEntry {
        $entry = $entry->fresh();

        if ($financialTitle && $entry->tenant_financial_title_uuid === null && (float) $entry->total_amount > 0) {
            $this->financial->issueReceivableForEntry($entry);
            $entry = $entry->fresh();
        }

        if ($nfseDraft && $entry->tenant_fiscal_document_uuid === null && $entry->tenant_financial_title_uuid !== null) {
            $this->fiscal->issueNfseForEntry($entry);
            $entry = $entry->fresh();
        }

        if ($nfseTransmit && $entry->tenant_fiscal_document_uuid !== null) {
            $this->fiscal->transmitNfseForEntry($entry);
            $entry = $entry->fresh();
        }

        return $entry;
    }

    /**
     * @return array{processed: int}
     */
    public function processMonth(
        Carbon $month,
        bool $financialTitle = true,
        bool $nfseDraft = true,
        bool $nfseTransmit = false,
    ): array {
        $billingMonth = $month->copy()->startOfMonth()->toDateString();
        $processed = 0;

        FieldLicenseBillingEntry::query()
            ->whereDate('billing_month', $billingMonth)
            ->orderBy('tenant_id')
            ->each(function (FieldLicenseBillingEntry $entry) use (
                $financialTitle,
                $nfseDraft,
                $nfseTransmit,
                &$processed,
            ) {
                if ((float) $entry->total_amount <= 0) {
                    return;
                }

                $this->processEntry($entry, $financialTitle, $nfseDraft, $nfseTransmit);
                $processed++;
            });

        return ['processed' => $processed];
    }
}
