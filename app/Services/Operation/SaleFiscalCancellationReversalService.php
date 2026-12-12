<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Exceptions\CancellationBlockedException;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Services\Cnab\BankSlipReversalService;
use App\Services\Financial\SettlementService;
use App\Services\Stock\SaleStockReservationService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Desfaz efeitos operacionais do faturamento quando a NF-e de venda é cancelada na SEFAZ,
 * permitindo faturar o pedido novamente (estoque, financeiro e situação comercial).
 */
class SaleFiscalCancellationReversalService
{
    public function __construct(
        private readonly SaleStockReservationService $saleStockReservation,
        private readonly SettlementService $settlementService,
        private readonly BankSlipReversalService $bankSlipReversalService,
    ) {}

    public function reverseWhenSaleOrigin(FiscalDocument $fiscalDocument): void
    {
        if (! in_array($fiscalDocument->type, [FiscalDocumentType::Nfe, FiscalDocumentType::Nfce], true)) {
            return;
        }

        if ($fiscalDocument->status !== 'cancelled') {
            return;
        }

        $fiscalDocument->loadMissing('commercialDocument');
        $sale = $fiscalDocument->commercialDocument;

        if (! $sale instanceof CommercialDocument || $sale->type !== CommercialDocumentType::Sale) {
            return;
        }

        if (filled($sale->pdv_session_id)) {
            return;
        }

        DB::transaction(function () use ($sale, $fiscalDocument) {
            $sale = $sale->fresh(['items.product', 'fiscalDocuments']);

            $this->reverseStock($sale);
            $this->reverseFinancialTitles($sale, $fiscalDocument);
            $this->reopenSaleStatus($sale);
        });
    }

    private function reverseStock(CommercialDocument $sale): void
    {
        $this->saleStockReservation->reverseFulfillment($sale);
        $this->saleStockReservation->reserve($sale);
    }

    private function reverseFinancialTitles(CommercialDocument $sale, FiscalDocument $fiscalDocument): void
    {
        $titles = FinancialTitle::query()
            ->where('commercial_document_id', $sale->id)
            ->where('status', '!=', 'cancelled')
            ->where(function ($query) use ($fiscalDocument) {
                $query->where('fiscal_document_id', $fiscalDocument->id)
                    ->orWhereNull('fiscal_document_id');
            })
            ->with('settlements')
            ->get();

        foreach ($titles as $title) {
            foreach ($title->settlements as $settlement) {
                if ($settlement->reversal()->exists()) {
                    continue;
                }

                try {
                    $this->settlementService->reverse(
                        $settlement,
                        'Cancelamento da NF-e vinculada à venda '.$sale->number,
                        fromDocumentLifecycle: true,
                    );
                } catch (InvalidArgumentException $exception) {
                    throw new CancellationBlockedException([
                        'Não foi possível estornar a baixa do título "'.$title->description.'": '.$exception->getMessage(),
                    ]);
                }
            }

            $this->bankSlipReversalService->handleTitleCancellation($title, 'fiscal_cancellation');

            $title->update(['status' => 'cancelled']);

            activity()
                ->performedOn($title)
                ->withProperties([
                    'action' => 'cancelled',
                    'source' => 'fiscal_cancellation',
                    'fiscal_document_id' => $fiscalDocument->id,
                ])
                ->log('Título cancelado pelo cancelamento da NF-e na SEFAZ');
        }
    }

    private function reopenSaleStatus(CommercialDocument $sale): void
    {
        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        if ($status !== CommercialDocumentStatus::Completed->value) {
            return;
        }

        $sale->update(['status' => CommercialDocumentStatus::Approved->value]);

        activity()
            ->performedOn($sale)
            ->withProperties(['action' => 'reopened_after_fiscal_cancellation'])
            ->log('Venda reaberta para novo faturamento após cancelamento da NF-e');
    }
}
