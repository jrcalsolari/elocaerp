<?php

namespace App\Services\Cnab;

use App\Cnab\CnabBankAdapterFactory;
use App\Cnab\Support\Cnab400ReturnFileBuilder;
use App\Enums\CnabFileStatus;
use App\Enums\CnabFileType;
use App\Models\BankSlip;
use App\Models\CnabFile;
use App\Models\CnabFileItem;
use App\Models\CnabOccurrence;
use App\Models\FinancialAccount;
use App\Services\Attachment\AttachmentService;
use App\Support\Storage\UserFileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CnabReturnService
{
    public function __construct(
        private readonly CnabOccurrenceProcessor $processor,
        private readonly AttachmentService $attachments,
    ) {}

    public function processUpload(FinancialAccount $account, UploadedFile $file): CnabFile
    {
        $content = $file->get();
        $hash = hash('sha256', $content);

        if (CnabFile::query()->where('file_hash', $hash)->exists()) {
            throw new InvalidArgumentException('Este arquivo de retorno já foi processado.');
        }

        $adapter = CnabBankAdapterFactory::forBankCode((string) $account->bank_code);

        if (! $adapter->capability()->return) {
            throw new InvalidArgumentException('Banco não suporta retorno CNAB.');
        }

        $items = $adapter->parseReturn($content);

        return DB::transaction(function () use ($account, $file, $content, $hash, $items) {
            $safeName = $this->attachments->sanitizeFilename($file->getClientOriginalName());
            $path = 'cnab/returns/'.now()->format('YmdHis').'_'.$safeName;
            UserFileStorage::put($path, $content);

            $cnabFile = CnabFile::query()->create([
                'type' => CnabFileType::Return,
                'financial_account_id' => $account->id,
                'bank_code' => (string) $account->bank_code,
                'layout' => $account->cnab_layout ?? '400',
                'sequence' => 0,
                'original_name' => $safeName,
                'storage_path' => $path,
                'file_hash' => $hash,
                'status' => CnabFileStatus::Processed,
                'items_count' => count($items),
                'total_amount' => 0,
                'created_by' => Auth::id(),
            ]);

            foreach ($items as $item) {
                $normalizedOurNumber = Cnab400ReturnFileBuilder::normalizeOurNumberForReturn(
                    (string) $account->bank_code,
                    $item->ourNumber,
                );

                $slip = BankSlip::query()
                    ->where('financial_account_id', $account->id)
                    ->where(function ($query) use ($item, $normalizedOurNumber) {
                        $query->where('our_number', $item->ourNumber)
                            ->orWhere('our_number', $normalizedOurNumber);
                    })
                    ->latest()
                    ->first();

                CnabFileItem::query()->create([
                    'cnab_file_id' => $cnabFile->id,
                    'bank_slip_id' => $slip?->id,
                    'financial_title_id' => $slip?->financial_title_id,
                    'our_number' => $item->ourNumber,
                    'occurrence_code' => $item->occurrenceCode,
                ]);

                if ($slip === null) {
                    continue;
                }

                $occurrence = CnabOccurrence::query()->create([
                    'financial_title_id' => $slip->financial_title_id,
                    'bank_slip_id' => $slip->id,
                    'cnab_file_id' => $cnabFile->id,
                    'direction' => 'return',
                    'event' => $item->event,
                    'bank_code' => $item->occurrenceCode,
                    'paid_amount' => $item->paidAmount,
                    'interest_amount' => $item->interestAmount,
                    'discount_amount' => $item->discountAmount,
                    'reasons' => $item->reasons,
                    'processed_at' => now(),
                ]);

                $this->processor->apply($slip, $occurrence, $item);
            }

            return $cnabFile;
        });
    }
}
