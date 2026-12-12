<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Operation\PurchaseStatusService;
use App\Services\Operation\ServiceOrderStatusService;
use App\Support\Commercial\QuotationItemClassifier;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CommercialDocumentShowResolver
{
    public function __construct(
        private readonly CommercialDocumentStatusService $statusService,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly RentalStateMachine $rentalStateMachine,
        private readonly ServiceOrderStatusService $serviceOrderStatusService,
        private readonly PurchaseStatusService $purchaseStatusService,
    ) {}

    /**
     * @return array{mode: string, panel?: string, title?: string, props?: array<string, mixed>, url?: string}
     */
    public function resolve(CommercialDocument $document): array
    {
        return match ($document->type) {
            CommercialDocumentType::Sale => $this->salePanel($document),
            CommercialDocumentType::Quotation => $this->quotationPanel($document),
            CommercialDocumentType::Rental,
            CommercialDocumentType::Negotiation,
            CommercialDocumentType::Proposal => $this->rentalPanel($document),
            CommercialDocumentType::Ticket => [
                'mode' => 'navigate',
                'url' => route('operation.tickets.show', $document),
            ],
            CommercialDocumentType::ServiceOrder => $this->serviceOrderPanel($document),
            CommercialDocumentType::PurchaseOrder => $this->purchasePanel($document),
            CommercialDocumentType::PurchaseQuote => $this->purchaseQuotePanel($document),
            default => throw new NotFoundHttpException('Visualização não disponível para este tipo de documento.'),
        };
    }

    /**
     * @return array{mode: string, panel: string, title: string, props: array<string, mixed>}
     */
    private function salePanel(CommercialDocument $document): array
    {
        $sale = $this->loadSale($document);

        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        return [
            'mode' => 'modal',
            'panel' => 'sale',
            'title' => 'Detalhe da venda',
            'props' => [
                'sale' => $sale,
                'transitions' => $this->statusService->availableTransitions($sale),
                'hasFinancialPosting' => $this->postingService->alreadyPosted($sale),
                'canCancel' => ! in_array($status, ['cancelled', 'completed'], true),
            ],
        ];
    }

    /**
     * @return array{mode: string, panel: string, title: string, props: array<string, mixed>}
     */
    private function quotationPanel(CommercialDocument $document): array
    {
        $quotation = $this->loadQuotation($document);

        $status = $quotation->status instanceof CommercialDocumentStatus
            ? $quotation->status->value
            : (string) $quotation->status;

        return [
            'mode' => 'modal',
            'panel' => 'quotation',
            'title' => $quotation->number ? "Orçamento {$quotation->number}" : 'Orçamento',
            'props' => [
                'quotation' => $quotation,
                'canEdit' => $status === CommercialDocumentStatus::Draft->value,
                'canCancel' => ! in_array($status, ['cancelled', 'completed'], true),
                'conversion' => QuotationItemClassifier::preview($quotation),
            ],
        ];
    }

    /**
     * @return array{mode: string, panel: string, title: string, props: array<string, mixed>}
     */
    private function rentalPanel(CommercialDocument $document): array
    {
        $rental = $this->loadRental($document);

        $status = $rental->status instanceof CommercialDocumentStatus
            ? $rental->status->value
            : (string) $rental->status;

        $cancelAssessment = app(RentalCancellationAssessor::class)->assess($rental);

        return [
            'mode' => 'modal',
            'panel' => 'rental',
            'title' => 'Detalhe da locação',
            'props' => [
                'rental' => $rental,
                'transitions' => $this->rentalStateMachine->availableTransitions($rental),
                'canCancel' => ! in_array($status, ['cancelled', 'completed', 'reversed'], true)
                    && $cancelAssessment['can_cancel'],
                'cancelAssessment' => $cancelAssessment,
            ],
        ];
    }

    /**
     * @return array{mode: string, panel: string, title: string, props: array<string, mixed>}
     */
    private function serviceOrderPanel(CommercialDocument $document): array
    {
        $order = CommercialDocument::query()
            ->with([
                'items.product',
                'parties.partner',
                'branch:id,name',
                'warehouse:id,name',
                'salesChannel:id,name',
                'costCenter:id,name',
                'asset:id,asset_tag,serial_number,product_id',
                'asset.product:id,name',
                'parent:id,number,type',
                'financialTitles',
                'attachments',
            ])
            ->find($document->id);

        if (! $order || $order->type !== CommercialDocumentType::ServiceOrder) {
            throw new NotFoundHttpException('Ordem de serviço não encontrada.');
        }

        $status = $order->status instanceof \BackedEnum ? $order->status->value : (string) $order->status;

        return [
            'mode' => 'modal',
            'panel' => 'service-order',
            'title' => $order->number ? "O.S. {$order->number}" : 'Ordem de serviço',
            'props' => [
                'record' => $order,
                'transitions' => $this->serviceOrderStatusService->availableTransitions($order),
                'hasFinancialPosting' => $this->postingService->alreadyPosted($order),
                'canCancel' => ! in_array($status, ['cancelled', 'completed'], true),
            ],
        ];
    }

    /**
     * @return array{mode: string, panel: string, title: string, props: array<string, mixed>}
     */
    private function purchasePanel(CommercialDocument $document): array
    {
        $purchase = CommercialDocument::query()
            ->with(['items.product', 'parties.partner', 'branch:id,name', 'warehouse:id,name', 'financialTitles'])
            ->find($document->id);

        if (! $purchase || $purchase->type !== CommercialDocumentType::PurchaseOrder) {
            throw new NotFoundHttpException('Compra não encontrada.');
        }

        $status = $purchase->status instanceof \BackedEnum ? $purchase->status->value : (string) $purchase->status;

        return [
            'mode' => 'modal',
            'panel' => 'purchase',
            'title' => $purchase->number ? "Compra {$purchase->number}" : 'Compra',
            'props' => [
                'purchase' => $purchase,
                'transitions' => $this->purchaseStatusService->availableTransitions($purchase),
                'hasFinancialPosting' => $this->postingService->alreadyPosted($purchase),
                'canCancel' => $status !== 'cancelled',
            ],
        ];
    }

    /**
     * @return array{mode: string, panel: string, title: string, props: array<string, mixed>}
     */
    private function purchaseQuotePanel(CommercialDocument $document): array
    {
        $quote = CommercialDocument::query()
            ->with(['items.product', 'parties.partner', 'branch:id,name'])
            ->find($document->id);

        if (! $quote || $quote->type !== CommercialDocumentType::PurchaseQuote) {
            throw new NotFoundHttpException('Cotação de compra não encontrada.');
        }

        return [
            'mode' => 'modal',
            'panel' => 'purchase-quote',
            'title' => $quote->number ? "Cotação {$quote->number}" : 'Cotação de compra',
            'props' => [
                'quote' => $quote,
                'supplierQuotes' => $quote->metadata['supplier_quotes'] ?? [],
            ],
        ];
    }

    private function loadQuotation(CommercialDocument $document): CommercialDocument
    {
        $quotation = CommercialDocument::query()
            ->with([
                'items.product:id,name,is_service,rental_enabled,sale_enabled',
                'parties.partner:id,name,email,phone,document',
                'branch:id,name',
                'warehouse:id,name',
                'salesChannel:id,name',
                'children:id,number,type,status,parent_id,total',
                'attachments',
            ])
            ->find($document->id);

        if (! $quotation || $quotation->type !== CommercialDocumentType::Quotation) {
            throw new NotFoundHttpException('Orçamento não encontrado.');
        }

        return $quotation;
    }

    private function loadSale(CommercialDocument $document): CommercialDocument
    {
        $sale = CommercialDocument::query()
            ->with(['items.product', 'parties.partner', 'branch:id,name', 'salesChannel:id,name', 'financialTitles'])
            ->find($document->id);

        if (! $sale || $sale->type !== CommercialDocumentType::Sale) {
            throw new NotFoundHttpException('Venda não encontrada.');
        }

        return $sale;
    }

    private function loadRental(CommercialDocument $document): CommercialDocument
    {
        $allowed = [
            CommercialDocumentType::Rental,
            CommercialDocumentType::Negotiation,
            CommercialDocumentType::Proposal,
        ];

        $rental = CommercialDocument::query()
            ->with(['items.product', 'parties.partner', 'branch:id,name', 'salesChannel:id,name', 'commitments'])
            ->find($document->id);

        if (! $rental || ! in_array($rental->type, $allowed, true)) {
            throw new NotFoundHttpException('Documento comercial não encontrado.');
        }

        return $rental;
    }
}
