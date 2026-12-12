<?php

namespace App\Services\Financial;

use App\Models\CashFlowEntry;
use App\Models\FinancialAccount;
use App\Models\FinancialTransfer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FinancialTransferService
{
    public function create(array $data): FinancialTransfer
    {
        if ($data['from_account_id'] === $data['to_account_id']) {
            throw new InvalidArgumentException('Conta de origem e destino devem ser diferentes.');
        }

        return DB::transaction(function () use ($data) {
            $transfer = FinancialTransfer::query()->create($data);

            $fromAccount = FinancialAccount::query()->lockForUpdate()->findOrFail($transfer->from_account_id);
            $toAccount = FinancialAccount::query()->lockForUpdate()->findOrFail($transfer->to_account_id);

            CashFlowEntry::query()->create([
                'financial_account_id' => $transfer->from_account_id,
                'type' => 'out',
                'amount' => $transfer->amount,
                'entry_date' => $transfer->transfer_date,
                'description' => $transfer->description ?? 'Transferência entre contas',
                'reference_type' => FinancialTransfer::class,
                'reference_id' => $transfer->id,
            ]);

            CashFlowEntry::query()->create([
                'financial_account_id' => $transfer->to_account_id,
                'type' => 'in',
                'amount' => $transfer->amount,
                'entry_date' => $transfer->transfer_date,
                'description' => $transfer->description ?? 'Transferência entre contas',
                'reference_type' => FinancialTransfer::class,
                'reference_id' => $transfer->id,
            ]);

            $fromAccount->decrement('balance', (float) $transfer->amount);
            $toAccount->increment('balance', (float) $transfer->amount);

            return $transfer;
        });
    }
}
