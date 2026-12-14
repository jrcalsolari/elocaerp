<?php

namespace App\Services\Fiscal;

use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;

class AutoFiscalEmissionService
{
    public function __construct(
        private readonly FiscalSettingService $fiscalSettings,
        private readonly FiscalBillingService $billingService,
        private readonly FiscalDocumentService $documentService,
    ) {}

    public function tryEmitForSale(CommercialDocument $document): ?FiscalDocument
    {
        if ($document->type !== CommercialDocumentType::Sale) {
            return null;
        }

        if (filled($document->pdv_session_id)) {
            return null;
        }

        return $this->tryEmit(
            $document,
            FiscalDocumentType::Nfe,
            $this->fiscalSettings->autoEmitSaleNfeMode(),
        );
    }

    public function tryEmitForServiceOrder(CommercialDocument $document): ?FiscalDocument
    {
        if ($document->type !== CommercialDocumentType::ServiceOrder) {
            return null;
        }

        return $this->tryEmit(
            $document,
            FiscalDocumentType::Nfse,
            $this->fiscalSettings->autoEmitServiceOrderNfseMode(),
        );
    }

    private function tryEmit(
        CommercialDocument $document,
        FiscalDocumentType $type,
        string $mode,
    ): ?FiscalDocument {
        if ($mode === '0' || $this->hasActiveFiscalDocument($document, $type)) {
            return null;
        }

        $reusable = $this->reusableDocument($document, $type);

        if ($reusable !== null) {
            return $this->reissue($document, $type, $mode, $reusable);
        }

        try {
            if ($mode === '2') {
                return $this->documentService->emitFromOrigin($document, $type);
            }

            return $this->billingService->createFromDocument($document, $type);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * QA2-COM-057: NF-e rejeitada (ou rascunho) da mesma origem é reaproveitada na reemissão: o conteúdo é refeito
     * com o documento atual (ex.: cliente trocado depois de reabrir) e o número rejeitado é mantido.
     */
    private function reissue(CommercialDocument $document, FiscalDocumentType $type, string $mode, FiscalDocument $reusable): ?FiscalDocument
    {
        try {
            $reusable = $this->documentService->prepareRejectedForReissue($reusable);

            if ((string) $reusable->status !== 'draft') {
                return null;
            }

            $reusable = $this->billingService->createFromDocument($document->fresh(), $type, $reusable);

            if ($mode === '2') {
                return $this->documentService->emitFromOrigin($document, $type);
            }

            return $reusable;
        } catch (\Throwable) {
            return null;
        }
    }

    private function reusableDocument(CommercialDocument $document, FiscalDocumentType $type): ?FiscalDocument
    {
        if (! $document->exists) {
            return null;
        }

        return $document->fiscalDocuments()
            ->where('type', $type)
            ->whereIn('status', ['draft', 'rejected'])
            ->latest()
            ->first();
    }

    protected function hasActiveFiscalDocument(CommercialDocument $document, FiscalDocumentType $type): bool
    {
        return $document->fiscalDocuments()
            ->where('type', $type)
            ->whereIn('status', ['pending', 'issued', 'authorized'])
            ->exists();
    }
}
