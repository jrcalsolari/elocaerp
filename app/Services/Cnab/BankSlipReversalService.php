<?php

namespace App\Services\Cnab;

use App\Enums\BankSlipStatus;
use App\Enums\CnabOccurrenceEvent;
use App\Models\BankSlip;
use App\Models\CnabOccurrence;
use App\Models\FinancialTitle;

class BankSlipReversalService
{
    public function handleTitleCancellation(FinancialTitle $title, string $reason = 'billing_reversal'): void
    {
        $slips = BankSlip::query()
            ->where('financial_title_id', $title->id)
            ->where('is_current', true)
            ->get();

        foreach ($slips as $slip) {
            if ($slip->status?->canLocalCancelOnReversal()) {
                $slip->update([
                    'status' => BankSlipStatus::Cancelled,
                    'is_current' => false,
                ]);

                continue;
            }

            if ($slip->requiresBankWriteOff()) {
                $slip->update(['status' => BankSlipStatus::WriteOffPending]);

                CnabOccurrence::query()->create([
                    'financial_title_id' => $title->id,
                    'bank_slip_id' => $slip->id,
                    'direction' => 'remittance',
                    'event' => CnabOccurrenceEvent::WriteOffRequested,
                    'bank_code' => '02',
                    'reasons' => [$reason],
                    'processed_at' => now(),
                ]);
            }
        }
    }
}
