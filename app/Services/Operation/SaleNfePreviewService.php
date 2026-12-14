<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalNumberSequence;
use App\Services\Fiscal\FiscalBillingService;
use App\Services\Fiscal\FiscalNumberingService;
use App\Services\Fiscal\NfeMakeAdapter;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleNfePreviewService
{
    public function __construct(
        private readonly FiscalBillingService $billing,
        private readonly FiscalNumberingService $numbering,
        private readonly NfeMakeAdapter $nfeMake,
    ) {}

    public function authorizedNfe(CommercialDocument $sale): ?FiscalDocument
    {
        return $sale->fiscalDocuments()
            ->where('type', FiscalDocumentType::Nfe)
            ->where('status', 'authorized')
            ->latest()
            ->first();
    }

    /**
     * QA2-COM-077: o documento fiscal autorizado da venda, NF-e ou NFC-e (venda do PDV). A NF-e tem precedência.
     */
    public function authorizedFiscalDocument(CommercialDocument $sale): ?FiscalDocument
    {
        return $this->authorizedNfe($sale)
            ?? $sale->fiscalDocuments()
                ->where('type', FiscalDocumentType::Nfce)
                ->where('status', 'authorized')
                ->latest()
                ->first();
    }

    /**
     * Monta o XML da NF-e sem numerar, transmitir ou persistir.
     * A DANFE desse XML sai como não protocolada (sem valor fiscal).
     */
    public function previewXml(CommercialDocument $sale): string
    {
        $this->assertPreviewable($sale);

        DB::beginTransaction();

        try {
            $document = $this->billing->createFromDocument($sale, FiscalDocumentType::Nfe);

            if ($document->type !== FiscalDocumentType::Nfe) {
                throw new InvalidArgumentException('Esta venda não gera NF-e.');
            }

            $document->series = $document->series ?: $this->numbering->defaultSeries(FiscalDocumentType::Nfe);
            $document->number = (string) $this->peekNextNumber($document);

            return $this->nfeMake->build($document);
        } finally {
            DB::rollBack();
        }
    }

    private function assertPreviewable(CommercialDocument $sale): void
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            throw new InvalidArgumentException('Somente pedido de venda gera pré-NF-e.');
        }

        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status
            : CommercialDocumentStatus::tryFrom((string) $sale->status);

        if ($status === CommercialDocumentStatus::Cancelled) {
            throw new InvalidArgumentException('Venda cancelada não gera pré-NF-e.');
        }

        $sale->loadMissing('items');

        if ($sale->items->isEmpty()) {
            throw new InvalidArgumentException('A venda não tem itens para gerar a pré-NF-e.');
        }
    }

    private function peekNextNumber(FiscalDocument $document): int
    {
        $environment = $document->branch?->fiscal_environment ?? 'homologation';

        $next = FiscalNumberSequence::query()
            ->where('branch_id', $document->branch_id)
            ->where('type', FiscalDocumentType::Nfe->value)
            ->where('series', (string) $document->series)
            ->where('environment', $environment)
            ->value('next_number');

        return max(1, (int) ($next ?: 1));
    }
}
