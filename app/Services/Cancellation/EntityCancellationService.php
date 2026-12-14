<?php

namespace App\Services\Cancellation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Services\Cnab\BankSlipReversalService;
use App\Services\Fiscal\OutgoingFiscalClosureService;
use App\Services\Operation\OperationalCommitmentService;
use App\Services\Operation\PurchaseStatusService;
use App\Services\Operation\SaleFleetAssetService;
use App\Services\Operation\SaleReturnService;
use App\Services\Stock\SaleStockReservationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class EntityCancellationService
{
    /**
     * Documentos com efeito (estoque, financeiro, fiscal ou frota) cujo cancelamento exige motivo, no lote e no
     * unitário (RN-AUD-05, QA2-COM-025/054/055).
     *
     * @var list<CommercialDocumentType>
     */
    public const REASON_DOCUMENT_TYPES = [
        CommercialDocumentType::Rental,
        CommercialDocumentType::Sale,
        CommercialDocumentType::PurchaseOrder,
        CommercialDocumentType::SaleReturn,
        CommercialDocumentType::ServiceOrder,
    ];

    /**
     * @var list<CommercialDocumentType>
     */
    public const BULK_REASON_DOCUMENT_TYPES = self::REASON_DOCUMENT_TYPES;

    /**
     * @param  callable(Model): void|null  $beforeCancel
     * @param  string|null  $reason  motivo do cancelamento (obrigatório para locação, RN-AUD-05)
     */
    public function cancel(Model $model, ?callable $beforeCancel = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($model, $beforeCancel, $reason) {
            $beforeCancel?->__invoke($model);

            if ($this->isAlreadyCancelled($model)) {
                return;
            }

            $this->assertReasonGiven($model, $reason);
            CancellationGuardRegistry::assertCanCancel($model);
            $this->applyCancellation($model, $reason);
        });
    }

    /**
     * @param  iterable<int, Model>  $models
     * @param  callable(Model): void|null  $beforeEach
     */
    public function bulkCancel(iterable $models, ?callable $beforeEach = null, ?string $reason = null): void
    {
        $collection = $models instanceof Collection ? $models : collect($models);

        DB::transaction(function () use ($collection, $beforeEach, $reason) {
            foreach ($collection as $model) {
                $beforeEach?->__invoke($model);

                if ($this->isAlreadyCancelled($model)) {
                    continue;
                }

                $this->assertReasonGiven($model, $reason, bulk: true);
                CancellationGuardRegistry::assertCanCancel($model);
            }

            foreach ($collection as $model) {
                if ($this->isAlreadyCancelled($model)) {
                    continue;
                }

                $this->applyCancellation($model, $reason);
            }
        });
    }

    /**
     * Documentos cujo cancelamento exige motivo (RN-AUD-05, QA2-COM-025/055): locação, venda, pedido de compra,
     * devolução de venda e O.S., no menu da linha, no painel, no seletor de situação e na API.
     */
    public function requiresReason(Model $model): bool
    {
        return $model instanceof CommercialDocument
            && in_array($model->type, self::REASON_DOCUMENT_TYPES, true);
    }

    /**
     * QA2-COM-054 (RN-AUD-05): no cancelamento em lote vale a mesma regra do unitário.
     */
    public function requiresBulkReason(Model $model): bool
    {
        return $this->requiresReason($model);
    }

    /**
     * Recusa (422 em `reason`) o cancelamento sem motivo de documento com efeito. Usado também pela O.S., que
     * cancela pela máquina de situação própria (QA2-COM-055).
     */
    public function assertReasonGiven(Model $model, ?string $reason, bool $bulk = false): void
    {
        $required = $bulk ? $this->requiresBulkReason($model) : $this->requiresReason($model);

        if ($required && mb_strlen(trim((string) $reason)) < 3) {
            throw ValidationException::withMessages([
                'reason' => $model instanceof CommercialDocument && $model->type === CommercialDocumentType::Rental
                    ? 'Informe o motivo do cancelamento da locação.'
                    : 'Informe o motivo do cancelamento.',
            ]);
        }
    }

    private function isAlreadyCancelled(Model $model): bool
    {
        return match ($model::class) {
            CommercialDocument::class => $this->commercialDocumentStatus($model) === CommercialDocumentStatus::Cancelled,
            FinancialTitle::class => $model->status === 'cancelled',
            default => false,
        };
    }

    private function applyCancellation(Model $model, ?string $reason = null): void
    {
        $reason = filled($reason) ? trim((string) $reason) : null;

        if ($model instanceof CommercialDocument) {
            app(OutgoingFiscalClosureService::class)->closeOpenDocuments($model);
        }

        if ($model instanceof CommercialDocument
            && $model->type === CommercialDocumentType::PurchaseOrder) {
            app(PurchaseStatusService::class)
                ->reverseStockForCancellation($model);
        }

        if ($model instanceof CommercialDocument
            && $model->type === CommercialDocumentType::SaleReturn) {
            // RN-AUD-02 (QA2-COM-063): estorna a entrada de estoque, o abatimento dos títulos da venda, as baixas
            // do reembolso e a venda de troca.
            app(SaleReturnService::class)->reverseForCancellation($model, $reason);
        }

        if ($model instanceof CommercialDocument
            && $model->type === CommercialDocumentType::Sale) {
            app(SaleStockReservationService::class)
                ->release($model->fresh('items'));
            // RN-PRD-07 / RN-AUD-02 (QA2-COM-044): o bem da frota vendido por esta venda volta para a frota.
            app(SaleFleetAssetService::class)->revert($model->fresh('items'));
        }

        match ($model::class) {
            CommercialDocument::class => $model->update(array_filter([
                'status' => CommercialDocumentStatus::Cancelled,
                'metadata' => $reason !== null ? $this->metadataWithReason($model, $reason) : null,
            ], fn ($value) => $value !== null)),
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
            // RN-AUD-02 (QA2-COM-023): cancelar libera os compromissos também no banco, não só no cálculo.
            app(OperationalCommitmentService::class)->syncWithOrigin($model->fresh());
        }

        activity()
            ->performedOn($model)
            ->withProperties(array_filter(['action' => 'cancelled', 'reason' => $reason]))
            ->log($reason !== null ? "Registro cancelado: {$reason}" : 'Registro cancelado');
    }

    /**
     * Grava o motivo no documento (metadata `cancellation`) e na atividade "Registro cancelado: …", para os
     * cancelamentos que não passam por {@see applyCancellation()} (O.S., QA2-COM-055).
     */
    public function recordReason(CommercialDocument $document, string $reason): void
    {
        $reason = trim($reason);

        $document->update(['metadata' => $this->metadataWithReason($document, $reason)]);

        activity()
            ->performedOn($document)
            ->withProperties(['action' => 'cancelled', 'reason' => $reason])
            ->log("Registro cancelado: {$reason}");
    }

    /**
     * @return array<string, mixed>
     */
    private function metadataWithReason(CommercialDocument $document, string $reason): array
    {
        return array_merge((array) ($document->metadata ?? []), [
            'cancellation' => [
                'reason' => $reason,
                'cancelled_at' => now()->toIso8601String(),
                'cancelled_by' => auth()->id(),
            ],
        ]);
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
            // QA2-FIN-006: baixa estornada não prende o título (compensação, RN-FIN-04).
            ->whereDoesntHave('settlements', fn ($settlements) => $settlements->whereDoesntHave('reversal'))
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
