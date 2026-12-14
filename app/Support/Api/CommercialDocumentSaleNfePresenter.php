<?php

namespace App\Support\Api;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Services\Operation\SaleNfeDanfeDeliveryService;
use App\Services\Operation\SaleNfePreviewService;

final class CommercialDocumentSaleNfePresenter
{
    public function __construct(
        private readonly SaleNfePreviewService $preview,
        private readonly SaleNfeDanfeDeliveryService $delivery,
        private readonly ApiLabelPresenter $labels,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function forDocument(CommercialDocument $document): ?array
    {
        if ($document->type !== CommercialDocumentType::Sale) {
            return null;
        }

        $authorized = $this->preview->authorizedFiscalDocument($document);
        $canDanfe = $this->delivery->canOfferDanfe($document);

        if (! $canDanfe && ! $authorized) {
            return [
                'can_danfe' => false,
                'is_authorized' => false,
                'is_preview' => false,
            ];
        }

        $statusFields = $authorized
            ? $this->labels->statusFields(
                EntityType::FiscalDocument,
                is_string($authorized->status) ? $authorized->status : (string) $authorized->status,
            )
            : ['status' => null, 'status_label' => null, 'status_tone' => null];

        return [
            'can_danfe' => $canDanfe,
            'is_authorized' => $authorized !== null,
            'is_preview' => $authorized === null && $canDanfe,
            'fiscal_document_id' => $authorized?->id,
            'type' => $authorized?->type?->value,
            'number' => $authorized?->number,
            'series' => $authorized?->series,
            'access_key' => $authorized?->access_key,
            'status' => $statusFields['status'],
            'status_label' => $statusFields['status_label'],
            'status_tone' => $statusFields['status_tone'],
            'authorized_at' => $authorized?->authorized_at?->toIso8601String(),
        ];
    }
}
