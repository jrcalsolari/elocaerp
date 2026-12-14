<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class RentalCancellationAssessor
{
    /**
     * @return array{
     *     can_cancel: bool,
     *     block_reason: ?string,
     *     has_settled_titles: bool,
     *     settled_titles_count: int,
     *     open_titles_count: int
     * }
     */
    public function assess(CommercialDocument $document): array
    {
        $blockReason = $this->blockingReason($document);
        $settledTitlesCount = $this->settledTitlesCount($document);
        $openTitlesCount = $this->openTitlesCount($document);

        return [
            'can_cancel' => $blockReason === null,
            'block_reason' => $blockReason,
            'has_settled_titles' => $settledTitlesCount > 0,
            'settled_titles_count' => $settledTitlesCount,
            'open_titles_count' => $openTitlesCount,
        ];
    }

    public function blockingReason(CommercialDocument $document): ?string
    {
        if (! $this->isRentalDocument($document)) {
            return null;
        }

        if ($this->hasOutstandingShippedProducts($document)) {
            return 'Existem produtos enviados que ainda não foram totalmente devolvidos. Registre a devolução completa antes de cancelar a locação.';
        }

        return null;
    }

    public function isRentalDocument(CommercialDocument $document): bool
    {
        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::tryFrom((string) $document->type);

        return in_array($type, [
            CommercialDocumentType::Rental,
            CommercialDocumentType::Negotiation,
            CommercialDocumentType::Proposal,
        ], true);
    }

    private function hasOutstandingShippedProducts(CommercialDocument $document): bool
    {
        $shippedByProduct = $this->shippedQuantitiesByProduct($document->id);
        $returnedByProduct = $this->returnedQuantitiesByProduct($document->id);

        foreach ($shippedByProduct as $productId => $shippedQty) {
            $returnedQty = (float) ($returnedByProduct[$productId] ?? 0);

            if ($shippedQty > $returnedQty + 0.0001) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int|string, float>
     */
    private function shippedQuantitiesByProduct(string $documentId): array
    {
        return $this->sumMovementItemQuantities(
            Shipment::query()
                ->where('origin_document_id', $documentId)
                ->where('status', 'shipped'),
        );
    }

    /**
     * @return array<int|string, float>
     */
    private function returnedQuantitiesByProduct(string $documentId): array
    {
        return $this->sumMovementItemQuantities(
            ReturnEntry::query()
                ->where('origin_document_id', $documentId)
                ->where('status', 'received'),
        );
    }

    /**
     * @param  Builder<Shipment|ReturnEntry>  $movementsQuery
     * @return array<int|string, float>
     */
    private function sumMovementItemQuantities($movementsQuery): array
    {
        /** @var Collection<int, object{product_id: int|string, total: float|string}> $rows */
        $rows = $movementsQuery
            ->join('commercial_document_items', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->selectRaw('commercial_document_items.product_id as product_id, SUM(commercial_document_items.quantity) as total')
            ->groupBy('commercial_document_items.product_id')
            ->get();

        return $rows
            ->mapWithKeys(fn ($row) => [$row->product_id => (float) $row->total])
            ->all();
    }

    private function settledTitlesCount(CommercialDocument $document): int
    {
        return FinancialTitle::query()
            ->where('commercial_document_id', $document->id)
            ->where(function ($query) {
                $query->where('status', 'paid')
                    ->orWhere('paid_amount', '>', 0);
            })
            ->count();
    }

    private function openTitlesCount(CommercialDocument $document): int
    {
        return FinancialTitle::query()
            ->where('commercial_document_id', $document->id)
            ->where('status', '!=', 'cancelled')
            ->where('paid_amount', '<=', 0)
            // QA2-FIN-006: baixa estornada não prende o título (compensação, RN-FIN-04).
            ->whereDoesntHave('settlements', fn ($settlements) => $settlements->whereDoesntHave('reversal'))
            ->count();
    }
}
