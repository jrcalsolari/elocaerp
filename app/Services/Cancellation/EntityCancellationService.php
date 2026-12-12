<?php

namespace App\Services\Cancellation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Services\Cnab\BankSlipReversalService;
use App\Services\Fiscal\OutgoingFiscalClosureService;
use App\Services\Operation\PurchaseStatusService;
use App\Services\Stock\SaleStockReservationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EntityCancellationService
{
    /**
     * @param  callable(Model): void|null  $beforeCancel
     */
    public function cancel(Model $model, ?callable $beforeCancel = null): void
    {
        DB::transaction(function () use ($model, $beforeCancel) {
            $beforeCancel?->__invoke($model);

            if ($this->isAlreadyCancelled($model)) {
                return;
            }

            CancellationGuardRegistry::assertCanCancel($model);
            $this->applyCancellation($model);
        });
    }

    /**
     * @param  iterable<int, Model>  $models
     * @param  callable(Model): void|null  $beforeEach
     */
    public function bulkCancel(iterable $models, ?callable $beforeEach = null): void
    {
        $collection = $models instanceof Collection ? $models : collect($models);

        DB::transaction(function () use ($collection, $beforeEach) {
            foreach ($collection as $model) {
                $beforeEach?->__invoke($model);

                if ($this->isAlreadyCancelled($model)) {
                    continue;
                }

                CancellationGuardRegistry::assertCanCancel($model);
            }

            foreach ($collection as $model) {
                if ($this->isAlreadyCancelled($model)) {
                    continue;
                }

                $this->applyCancellation($model);
            }
        });
    }

    private function isAlreadyCancelled(Model $model): bool
    {
        return match ($model::class) {
            CommercialDocument::class => $this->commercialDocumentStatus($model) === CommercialDocumentStatus::Cancelled,
            FinancialTitle::class => $model->status === 'cancelled',
            default => false,
        };
    }

    private function applyCancellation(Model $model): void
    {
        if ($model instanceof CommercialDocument) {
            app(OutgoingFiscalClosureService::class)->closeOpenDocuments($model);
        }

        if ($model instanceof CommercialDocument
            && $model->type === CommercialDocumentType::PurchaseOrder) {
            app(PurchaseStatusService::class)
                ->reverseStockForCancellation($model);
        }

        if ($model instanceof CommercialDocument
            && $model->type === CommercialDocumentType::Sale) {
            app(SaleStockReservationService::class)
                ->release($model->fresh('items'));
        }

        match ($model::class) {
            CommercialDocument::class => $model->update(['status' => CommercialDocumentStatus::Cancelled]),
            FinancialTitle::class => $model->update(['status' => 'cancelled']),
            default => throw new InvalidArgumentException(
                'Cancelamento não suportado para '.class_basename($model),
            ),
        };

        if ($model instanceof FinancialTitle) {
            app(BankSlipReversalService::class)
                ->handleTitleCancellation($model, 'title_cancellation');
        }

        if ($model instanceof CommercialDocument) {
            $this->cancelOpenFinancialTitlesFromDocument($model);
            $this->cancelPendingBillingCyclesFromDocument($model);
        }

        activity()
            ->performedOn($model)
            ->withProperties(['action' => 'cancelled'])
            ->log('Registro cancelado');
    }

    private function cancelPendingBillingCyclesFromDocument(CommercialDocument $document): void
    {
        BillingCycle::query()
            ->where('commercial_document_id', $document->id)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled']);
    }

    private function cancelOpenFinancialTitlesFromDocument(CommercialDocument $document): void
    {
        FinancialTitle::query()
            ->where('commercial_document_id', $document->id)
            ->where('status', '!=', 'cancelled')
            ->where('paid_amount', '<=', 0)
            ->whereDoesntHave('settlements')
            ->each(function (FinancialTitle $title) {
                $title->update(['status' => 'cancelled']);

                activity()
                    ->performedOn($title)
                    ->withProperties([
                        'action' => 'cancelled',
                        'source' => 'commercial_document',
                        'commercial_document_id' => $title->commercial_document_id,
                    ])
                    ->log('Título cancelado pelo documento de origem');
            });
    }

    private function commercialDocumentStatus(CommercialDocument $document): ?CommercialDocumentStatus
    {
        return $document->status instanceof CommercialDocumentStatus
            ? $document->status
            : CommercialDocumentStatus::tryFrom((string) $document->status);
    }

    public function entityLabel(Model $model): ?string
    {
        if ($model instanceof CommercialDocument && filled($model->number)) {
            return "documento {$model->number}";
        }

        if ($model instanceof FinancialTitle && filled($model->description)) {
            return "título \"{$model->description}\"";
        }

        return null;
    }
}
