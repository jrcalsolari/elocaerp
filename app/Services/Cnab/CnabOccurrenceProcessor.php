<?php

namespace App\Services\Cnab;

use App\Cnab\Dto\ReturnItem;
use App\Enums\BankSlipStatus;
use App\Enums\CnabOccurrenceEvent;
use App\Models\BankSlip;
use App\Models\CnabOccurrence;
use App\Models\FinancialSettlement;
use App\Services\Financial\SettlementService;

class CnabOccurrenceProcessor
{
    public function __construct(
        private readonly SettlementService $settlementService,
    ) {}

    public function apply(BankSlip $slip, CnabOccurrence $occurrence, ReturnItem $item): void
    {
        $title = $slip->financialTitle()->withTrashed()->first();

        if ($title === null) {
            return;
        }

        match ($item->event) {
            CnabOccurrenceEvent::Registered => $slip->update(['status' => BankSlipStatus::Registered]),
            CnabOccurrenceEvent::Rejected => $slip->update(['status' => BankSlipStatus::Rejected]),
            CnabOccurrenceEvent::Paid => $this->settleFromReturn($slip, $occurrence, $item),
            CnabOccurrenceEvent::WrittenOff => $slip->update(['status' => BankSlipStatus::WrittenOff]),
            CnabOccurrenceEvent::ProtestScheduled => $slip->update(['status' => BankSlipStatus::Registered]),
            CnabOccurrenceEvent::Protested => $slip->update(['status' => BankSlipStatus::Protested]),
            CnabOccurrenceEvent::Negativated => $slip->update(['status' => BankSlipStatus::Negativated]),
            default => null,
        };
    }

    private function settleFromReturn(BankSlip $slip, CnabOccurrence $occurrence, ReturnItem $item): void
    {
        $title = $slip->financialTitle;

        if ($title === null || $title->status === 'cancelled') {
            $slip->update(['status' => BankSlipStatus::Paid]);

            return;
        }

        if ($title->status === 'paid') {
            $slip->update(['status' => BankSlipStatus::Paid]);

            return;
        }

        $amount = $item->paidAmount ?? (float) $title->remainingAmount();

        /** @var FinancialSettlement $settlement */
        $settlement = $this->settlementService->settle($title, [
            'amount' => $amount,
            'settled_at' => $item->creditDate ?? now()->toDateString(),
            'financial_account_id' => $slip->financial_account_id,
            'payment_method_id' => $slip->payment_method_id,
            'notes' => 'Baixa automática via retorno CNAB',
            'from_cnab' => true,
        ]);

        $settlement->update(['cnab_occurrence_id' => $occurrence->id]);
        $slip->update(['status' => BankSlipStatus::Paid]);
    }
}
