<?php

namespace App\Services\Organization;

use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Models\CommercialDocument;
use App\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

class DocumentSequenceService
{
    /** @var array<string, string> */
    private const DEFAULT_PREFIXES = [
        CommercialDocumentType::PurchaseOrder->value => 'PC-',
        CommercialDocumentType::PurchaseQuote->value => 'COT-',
        CommercialDocumentType::Sale->value => 'VEN-',
        CommercialDocumentType::Quotation->value => 'ORC-',
        CommercialDocumentType::Rental->value => 'LOC-',
        CommercialDocumentType::Proposal->value => 'PRO-',
        CommercialDocumentType::Negotiation->value => 'NEG-',
        CommercialDocumentType::ServiceOrder->value => 'OS-',
        CommercialDocumentType::Ticket->value => 'CH-',
        CommercialDocumentType::SaleReturn->value => 'DEV-',
        FiscalDocumentType::RentalInvoice->value => 'FAT-',
    ];

    public function allocate(string $documentType, ?string $branchId = null): string
    {
        return DB::transaction(function () use ($documentType, $branchId) {
            $sequence = $this->lockSequence($documentType, $branchId);
            $number = (int) $sequence->next_number;
            $sequence->update(['next_number' => $number + 1]);

            return ($sequence->prefix ?? '').$number;
        });
    }

    public function preview(string $documentType, ?string $branchId = null): string
    {
        $sequence = $this->findSequence($documentType, $branchId);

        return ($sequence->prefix ?? '').(int) $sequence->next_number;
    }

    public function backfillMissingNumbers(string $documentType): int
    {
        $updated = 0;

        CommercialDocument::query()
            ->where('type', $documentType)
            ->where(function ($query) {
                $query->whereNull('number')->orWhere('number', '');
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->each(function (CommercialDocument $document) use ($documentType, &$updated) {
                $document->update([
                    'number' => $this->allocate($documentType, $document->branch_id),
                ]);
                $updated++;
            });

        return $updated;
    }

    private function lockSequence(string $documentType, ?string $branchId): DocumentSequence
    {
        if ($branchId !== null) {
            $sequence = DocumentSequence::query()
                ->where('document_type', $documentType)
                ->where('branch_id', $branchId)
                ->lockForUpdate()
                ->first();

            if ($sequence) {
                return $sequence;
            }
        }

        $sequence = DocumentSequence::query()
            ->where('document_type', $documentType)
            ->whereNull('branch_id')
            ->lockForUpdate()
            ->first();

        if ($sequence) {
            return $sequence;
        }

        return DocumentSequence::query()->create([
            'document_type' => $documentType,
            'branch_id' => null,
            'prefix' => self::DEFAULT_PREFIXES[$documentType] ?? '',
            'next_number' => 1,
        ]);
    }

    private function findSequence(string $documentType, ?string $branchId): DocumentSequence
    {
        if ($branchId !== null) {
            $sequence = DocumentSequence::query()
                ->where('document_type', $documentType)
                ->where('branch_id', $branchId)
                ->first();

            if ($sequence) {
                return $sequence;
            }
        }

        return DocumentSequence::query()->firstOrCreate(
            [
                'document_type' => $documentType,
                'branch_id' => null,
            ],
            [
                'prefix' => self::DEFAULT_PREFIXES[$documentType] ?? '',
                'next_number' => 1,
            ],
        );
    }
}
