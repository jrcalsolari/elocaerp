<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Exceptions\CancellationBlockedException;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Services\Cnab\BankSlipReversalService;
use App\Services\Stock\SaleStockReservationService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleReopeningService
{
    public function __construct(
        private readonly SaleStockReservationService $saleStockReservation,
        private readonly BankSlipReversalService $bankSlipReversalService,
    ) {}

    public function canReopenForEditing(CommercialDocument $sale): bool
    {
        try {
            $this->assertCanReopen($sale);

            return true;
        } catch (InvalidArgumentException|CancellationBlockedException) {
            return false;
        }
    }

    public function reopenForEditing(CommercialDocument $sale): CommercialDocument
    {
        $this->assertCanReopen($sale);

        return DB::transaction(function () use ($sale) {
            $sale = $sale->fresh(['items']);

            if ($sale->warehouse_id !== null) {
                $this->saleStockReservation->release($sale);
            }

            $this->cancelOpenFinancialTitles($sale);

            $sale->update(['status' => CommercialDocumentStatus::Draft->value]);

            activity()
                ->performedOn($sale)
                ->withProperties(['action' => 'reopened_for_editing'])
                ->log('Venda reaberta para edição antes do faturamento fiscal');

            return $sale->fresh(['items', 'parties']);
        });
    }

    public function hasAuthorizedSaleNfe(CommercialDocument $sale): bool
    {
        $sale->loadMissing('fiscalDocuments');

        return $sale->fiscalDocuments->contains(
            fn ($doc) => ($doc->type instanceof FiscalDocumentType ? $doc->type : FiscalDocumentType::tryFrom((string) $doc->type)) === FiscalDocumentType::Nfe
                && (string) ($doc->status instanceof \BackedEnum ? $doc->status->value : $doc->status) === 'authorized',
        );
    }

    private function assertCanReopen(CommercialDocument $sale): void
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            throw new InvalidArgumentException('Documento inválido.');
        }

        if (filled($sale->pdv_session_id)) {
            throw new InvalidArgumentException('Vendas do PDV não podem ser reabertas por aqui.');
        }

        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        if ($status === CommercialDocumentStatus::Cancelled->value) {
            throw new InvalidArgumentException('Venda cancelada não pode ser reaberta.');
        }

        if ($status === CommercialDocumentStatus::Draft->value) {
            throw new InvalidArgumentException('A venda já está em rascunho.');
        }

        if ($this->hasAuthorizedSaleNfe($sale)) {
            throw new InvalidArgumentException('Não é possível reabrir: a NF-e já foi autorizada. Use devolução de venda se necessário.');
        }

        $paidTitles = FinancialTitle::query()
            ->where('commercial_document_id', $sale->id)
            ->where('status', '!=', 'cancelled')
            ->where(function ($query) {
                $query->where('paid_amount', '>', 0)
                    ->orWhere('status', 'paid');
            })
            ->exists();

        if ($paidTitles) {
            throw new CancellationBlockedException([
                'há títulos recebidos ou baixados — estorne as baixas antes de reabrir o pedido',
            ]);
        }
    }

    private function cancelOpenFinancialTitles(CommercialDocument $sale): void
    {
        FinancialTitle::query()
            ->where('commercial_document_id', $sale->id)
            ->where('status', '!=', 'cancelled')
            ->where('paid_amount', '<=', 0)
            ->whereDoesntHave('settlements')
            ->each(function (FinancialTitle $title) {
                $this->bankSlipReversalService->handleTitleCancellation($title, 'sale_reopen');
                $title->update(['status' => 'cancelled']);
            });
    }
}
