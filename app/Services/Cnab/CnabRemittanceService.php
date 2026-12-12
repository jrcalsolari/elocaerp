<?php

namespace App\Services\Cnab;

use App\Cnab\CnabBankAdapterFactory;
use App\Cnab\Dto\CnabInstructions;
use App\Cnab\Dto\RemittanceContext;
use App\Enums\BankSlipStatus;
use App\Enums\CnabFileStatus;
use App\Enums\CnabFileType;
use App\Enums\CnabOccurrenceEvent;
use App\Enums\CnabRemittanceMovement;
use App\Models\BankSlip;
use App\Models\CnabFile;
use App\Models\CnabFileItem;
use App\Models\CnabOccurrence;
use App\Models\FinancialAccount;
use App\Support\Storage\UserFileStorage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CnabRemittanceService
{
    /**
     * @param  Collection<int, BankSlip>|list<BankSlip>  $slips
     */
    public function generate(
        FinancialAccount $account,
        Collection|array $slips,
        CnabRemittanceMovement $movement = CnabRemittanceMovement::Entry,
    ): CnabFile {
        $slips = collect($slips);

        if ($slips->isEmpty()) {
            throw new InvalidArgumentException('Selecione ao menos um boleto.');
        }

        $adapter = CnabBankAdapterFactory::forBankCode((string) $account->bank_code);

        if (! $adapter->capability()->remittance) {
            throw new InvalidArgumentException('Banco não suporta remessa CNAB.');
        }

        return DB::transaction(function () use ($account, $slips, $movement, $adapter) {
            $account = FinancialAccount::query()->lockForUpdate()->findOrFail($account->id);
            $sequence = (int) $account->next_remittance_number;

            $contexts = $slips->map(function (BankSlip $slip) use ($movement) {
                $this->assertSlipEligibleForMovement($slip, $movement);

                return new RemittanceContext(
                    slip: $slip->loadMissing('financialTitle.partner'),
                    movement: $movement,
                    instructions: CnabInstructions::fromArray($slip->instructions_snapshot),
                );
            })->all();

            $content = $adapter->generateRemittance($account, $contexts, $sequence);
            $hash = hash('sha256', $content);
            $filename = sprintf('REM%s_%s.REM', $account->bank_code, str_pad((string) $sequence, 7, '0', STR_PAD_LEFT));
            $path = 'cnab/remittances/'.$filename;

            UserFileStorage::put($path, $content);
            $account->increment('next_remittance_number');

            $total = $slips->sum(fn (BankSlip $slip) => (float) $slip->financialTitle->remainingAmount());

            $file = CnabFile::query()->create([
                'type' => CnabFileType::Remittance,
                'financial_account_id' => $account->id,
                'bank_code' => (string) $account->bank_code,
                'layout' => $account->cnab_layout ?? '400',
                'sequence' => $sequence,
                'original_name' => $filename,
                'storage_path' => $path,
                'file_hash' => $hash,
                'status' => CnabFileStatus::Generated,
                'items_count' => $slips->count(),
                'total_amount' => $total,
                'meta' => ['movement' => $movement->value],
                'created_by' => Auth::id(),
            ]);

            foreach ($slips as $slip) {
                $newStatus = $movement === CnabRemittanceMovement::WriteOff
                    ? BankSlipStatus::WriteOffPending
                    : BankSlipStatus::Remitted;

                $slip->update(['status' => $newStatus]);

                CnabFileItem::query()->create([
                    'cnab_file_id' => $file->id,
                    'bank_slip_id' => $slip->id,
                    'financial_title_id' => $slip->financial_title_id,
                    'our_number' => $slip->our_number,
                    'movement' => $movement->value,
                ]);

                CnabOccurrence::query()->create([
                    'financial_title_id' => $slip->financial_title_id,
                    'bank_slip_id' => $slip->id,
                    'cnab_file_id' => $file->id,
                    'direction' => 'remittance',
                    'event' => $movement === CnabRemittanceMovement::WriteOff
                        ? CnabOccurrenceEvent::WriteOffRequested
                        : CnabOccurrenceEvent::RemittanceGenerated,
                    'bank_code' => $movement->value,
                    'processed_at' => now(),
                ]);
            }

            return $file;
        });
    }

    private function assertSlipEligibleForMovement(BankSlip $slip, CnabRemittanceMovement $movement): void
    {
        match ($movement) {
            CnabRemittanceMovement::Entry => $this->assertInStatus($slip, [BankSlipStatus::Draft, BankSlipStatus::Rejected]),
            CnabRemittanceMovement::WriteOff => $this->assertInStatus($slip, [
                BankSlipStatus::WriteOffPending,
                BankSlipStatus::Remitted,
                BankSlipStatus::Registered,
            ]),
            default => throw new InvalidArgumentException('Movimento de remessa não suportado.'),
        };
    }

    /**
     * @param  list<BankSlipStatus>  $allowed
     */
    private function assertInStatus(BankSlip $slip, array $allowed): void
    {
        if (! in_array($slip->status, $allowed, true)) {
            throw new InvalidArgumentException("Boleto {$slip->our_number} não está elegível para esta remessa.");
        }
    }
}
