<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Exceptions\CancellationBlockedException;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Services\Cancellation\EntityCancellationService;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Notifications\DomainNotificationDispatcher;
use App\Services\Operation\OperationalCommitmentService;
use App\Services\Operation\SaleBillingService;
use App\Services\Operation\SaleFleetAssetService;
use App\Services\Status\StatusDefinitionService;
use App\Services\Status\StatusTransitionContext;
use App\Services\Stock\SaleStockReservationService;
use App\Support\Status\BaseState;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CommercialDocumentStatusService
{
    public function __construct(
        private readonly StatusDefinitionService $statusDefinitions,
        private readonly FinancialDocumentPostingService $postingService,
    ) {}

    /**
     * @param  string|null  $reason  motivo do cancelamento (obrigatório ao cancelar documento com efeito, RN-AUD-05)
     */
    public function transition(CommercialDocument $document, string $toStatus, ?string $reason = null): CommercialDocument
    {
        return DB::transaction(function () use ($document, $toStatus, $reason) {
            /*
             * QA2-FIN-001: o documento é travado e relido dentro da transação. Duas aprovações simultâneas (duplo
             * clique, duas abas) serializam aqui; a segunda vê a situação já aprovada e não repete efeito nenhum.
             */
            $document = CommercialDocument::query()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();

            $fromStatus = $document->status instanceof CommercialDocumentStatus
                ? $document->status->value
                : (string) $document->status;

            if ($fromStatus === $toStatus) {
                return $document->fresh(['items', 'parties', 'branch']);
            }

            if (! $this->moduleFor($document)->allowsBaseTransition($fromStatus, $toStatus)) {
                throw new InvalidArgumentException("Transição não permitida: {$this->safeLabel($document, $fromStatus)} → {$this->safeLabel($document, $toStatus)}.");
            }

            if ($this->statusDefinitions->blocksEditing(EntityType::CommercialDocument, $fromStatus)) {
                throw new InvalidArgumentException('Documento bloqueado para edição nesta situação.');
            }

            // QA2-FIN-002 (RN-AUD-06): cancelar pela situação passa pelo mesmo serviço do "Cancelar" do menu.
            if ($toStatus === CommercialDocumentStatus::Cancelled->value) {
                return $this->cancelThroughCancellationService($document, $reason);
            }

            $document->update(['status' => $toStatus]);
            $document = $document->fresh(['items', 'parties', 'branch']);

            if ($document->type === CommercialDocumentType::Rental) {
                app(OperationalCommitmentService::class)->syncWithOrigin($document);
            }

            if ($document->type === CommercialDocumentType::Sale) {
                $this->applySaleStockEffects($document, $fromStatus, $toStatus);
                $document = $document->fresh(['items', 'parties', 'branch']);
            }

            $fiscalDocument = null;
            if ($document->type === CommercialDocumentType::Sale
                && $toStatus === CommercialDocumentStatus::Approved->value) {
                $fiscalDocument = app(SaleBillingService::class)->tryAutoFiscalOnApproval($document);
            }

            // QA2-FIN-003: aprovada com falta de estoque, a venda lança o financeiro; só a NF-e espera a cobertura.
            $this->postingService->postFromCommercialDocument(
                $document,
                fiscalDocument: $fiscalDocument instanceof FiscalDocument ? $fiscalDocument : null,
                statusKey: $toStatus,
            );

            app(DomainNotificationDispatcher::class)
                ->commercialDocumentStatusChanged($document, $toStatus);

            return $document;
        });
    }

    /**
     * Venda em aberto/aprovada reserva o que vai consumir (QA2-COM-047, RN-PRD-06), e o bem da frota só fica
     * vendido enquanto a venda está aprovada (QA2-COM-044, RN-PRD-07).
     */
    private function applySaleStockEffects(CommercialDocument $sale, string $fromStatus, string $toStatus): void
    {
        $open = [CommercialDocumentStatus::Draft->value, CommercialDocumentStatus::Pending->value, CommercialDocumentStatus::Approved->value];

        if (filled($sale->warehouse_id) && in_array($toStatus, $open, true)) {
            app(SaleStockReservationService::class)->ensureReserved($sale->fresh('items.product'));
        }

        $fleet = app(SaleFleetAssetService::class);

        if ($toStatus === CommercialDocumentStatus::Approved->value) {
            try {
                $fleet->sell($sale);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['status' => $exception->getMessage()]);
            }

            return;
        }

        if ($fromStatus === CommercialDocumentStatus::Approved->value && in_array($toStatus, $open, true)) {
            $fleet->revert($sale);
        }
    }

    private function safeLabel(CommercialDocument $document, string $status): string
    {
        return CommercialDocumentStatus::tryFrom($status) !== null ? $this->labelFor($document, $status) : $status;
    }

    private function cancelThroughCancellationService(CommercialDocument $document, ?string $reason = null): CommercialDocument
    {
        try {
            // QA2-COM-055: o seletor de situação também exige o motivo (o do POST ou o comentário da transição).
            app(EntityCancellationService::class)->cancel(
                $document,
                reason: filled($reason) ? $reason : app(StatusTransitionContext::class)->comment(),
            );
        } catch (CancellationBlockedException $exception) {
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }

        $document = $document->fresh(['items', 'parties', 'branch']);

        app(DomainNotificationDispatcher::class)
            ->commercialDocumentStatusChanged($document, CommercialDocumentStatus::Cancelled->value);

        return $document;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function availableTransitions(CommercialDocument $document): array
    {
        $fromStatus = $document->status instanceof CommercialDocumentStatus
            ? $document->status->value
            : (string) $document->status;

        $targets = $this->targetsFor($document, $fromStatus);

        return collect($targets)
            ->map(fn (string $value) => [
                'value' => $value,
                'label' => $this->labelFor($document, $value),
            ])
            ->values()
            ->all();
    }

    /**
     * Enquanto a venda ainda pode ser faturada, finalizar fica fora da lista.
     * Faturar aprova, lança o financeiro, transmite a NF-e e conclui o pedido quando ela é autorizada.
     *
     * @return array<int, string>
     */
    private function targetsFor(CommercialDocument $document, string $fromStatus): array
    {
        $module = $this->moduleFor($document);
        $from = $module->baseState($fromStatus);
        $targets = collect($module->baseStates())
            ->filter(fn (BaseState $base) => $from !== null && $base->key !== $fromStatus
                && $from->allowsTransitionTo($base->key) && ! $base->isSystemOnly())
            ->map(fn (BaseState $base) => $base->key)
            ->values()
            ->all();

        if ($document->type !== CommercialDocumentType::Sale) {
            return $targets;
        }

        $billing = app(SaleBillingService::class)->presentation($document);

        if (! ($billing['can_bill'] ?? false)) {
            return $targets;
        }

        return array_values(array_filter(
            $targets,
            fn (string $value) => $value !== CommercialDocumentStatus::Completed->value,
        ));
    }

    public function labelFor(CommercialDocument $document, string $status): string
    {
        $entityType = match ($document->type) {
            CommercialDocumentType::Sale => EntityType::Sale,
            CommercialDocumentType::Quotation => EntityType::Quotation,
            default => null,
        };

        if ($entityType !== null) {
            $label = $this->statusDefinitions->find($entityType, $status)?->label;

            if (filled($label)) {
                return $label;
            }
        }

        return CommercialDocumentStatus::from($status)->label();
    }

    public function supportsStatusWorkflow(CommercialDocumentType $type): bool
    {
        return in_array($type, [CommercialDocumentType::Sale, CommercialDocumentType::Quotation], true);
    }

    /**
     * Transições: fonte única no módulo de situação do tipo do documento (venda, orçamento, genérico).
     */
    private function moduleFor(CommercialDocument $document): StatusModuleDefinition
    {
        $registry = app(StatusModuleRegistry::class);

        return $registry->forRecord($document) ?? $registry->for(EntityType::CommercialDocument);
    }
}
