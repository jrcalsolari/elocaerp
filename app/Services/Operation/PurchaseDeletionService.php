<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentTax;
use App\Models\StockMovement;
use App\Services\Financial\FinancialDocumentPostingService;
use InvalidArgumentException;

class PurchaseDeletionService
{
    public function __construct(
        private readonly FinancialDocumentPostingService $postingService,
    ) {}

    public function deletionBlockReason(CommercialDocument $document): ?string
    {
        $this->assertPurchaseOrder($document);

        $status = $this->statusValue($document);

        if ($status === 'approved') {
            return 'Compra confirmada não pode ser excluída. Cancele-a para manter o histórico.';
        }

        if ($status === 'cancelled') {
            return 'Compra cancelada não pode ser excluída.';
        }

        if ($this->postingService->alreadyPosted($document)) {
            return 'Compra possui lançamentos financeiros.';
        }

        if (StockMovement::query()
            ->where('reference_type', CommercialDocument::class)
            ->where('reference_id', $document->id)
            ->exists()) {
            return 'Compra possui movimentações de estoque.';
        }

        return null;
    }

    public function canDelete(CommercialDocument $document): bool
    {
        return $this->deletionBlockReason($document) === null;
    }

    public function delete(CommercialDocument $document): void
    {
        if ($reason = $this->deletionBlockReason($document)) {
            throw new InvalidArgumentException($reason);
        }

        $this->deleteLinkedFiscalDocuments($document);
    }

    private function deleteLinkedFiscalDocuments(CommercialDocument $document): void
    {
        FiscalDocument::query()
            ->where('commercial_document_id', $document->id)
            ->with('items')
            ->get()
            ->each(function (FiscalDocument $fiscalDocument) {
                $itemIds = $fiscalDocument->items->pluck('id');

                if ($itemIds->isNotEmpty()) {
                    FiscalDocumentTax::query()
                        ->whereIn('fiscal_document_item_id', $itemIds)
                        ->delete();
                }

                $fiscalDocument->items()->delete();
                $fiscalDocument->delete();
            });
    }

    private function statusValue(CommercialDocument $document): string
    {
        return $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;
    }

    private function assertPurchaseOrder(CommercialDocument $document): void
    {
        if ($document->type !== CommercialDocumentType::PurchaseOrder) {
            throw new InvalidArgumentException('Documento não é pedido de compra.');
        }
    }
}
