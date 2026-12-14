<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\Warehouse;
use App\Services\Cancellation\EntityCancellationService;
use App\Services\Cockpit\CockpitBroadcastService;
use App\Services\Commercial\DocumentStatusIntervalRecorder;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Fiscal\AutoFiscalEmissionService;
use App\Services\Status\StatusDefinitionService;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use App\Support\Status\BaseState;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ServiceOrderStatusService
{
    public function __construct(
        private readonly StatusDefinitionService $statusDefinitions,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly StockLedger $stockLedger,
        private readonly AutoFiscalEmissionService $autoFiscalEmission,
        private readonly DocumentStatusIntervalRecorder $statusIntervals,
    ) {}

    /**
     * @param  string|null  $reason  motivo do cancelamento: obrigatório ao ir para `cancelled` (RN-AUD-05, QA2-COM-055)
     */
    public function transition(CommercialDocument $document, string $toStatus, ?string $reason = null): CommercialDocument
    {
        $this->assertServiceOrder($document);

        $fromStatus = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        if ($fromStatus === $toStatus) {
            return $document;
        }

        if (! $this->module()->allowsBaseTransition($fromStatus, $toStatus)) {
            // QA2-COM-060: mensagem com os nomes das situações (o controller devolve 422 em `status`).
            // QA2-X-027: nunca a chave crua; situação que a ordem de serviço não tem recebe mensagem própria.
            $toLabel = $this->statusLabel($toStatus);

            throw new InvalidArgumentException($toLabel === null
                ? 'Situação inexistente para ordem de serviço.'
                : sprintf('Transição não permitida: %s → %s.', $this->statusLabel($fromStatus) ?? $fromStatus, $toLabel));
        }

        if ($this->statusDefinitions->blocksEditing(EntityType::ServiceOrder, $fromStatus)) {
            throw new InvalidArgumentException('Ordem de serviço bloqueada para edição nesta situação.');
        }

        $cancellation = app(EntityCancellationService::class);

        if ($toStatus === 'cancelled') {
            $cancellation->assertReasonGiven($document, $reason);
        }

        return DB::transaction(function () use ($document, $toStatus, $fromStatus, $reason, $cancellation) {
            $document->update(['status' => $toStatus]);

            if ($toStatus === 'cancelled' && filled($reason)) {
                $cancellation->recordReason($document, (string) $reason);
            }
            $this->statusIntervals->recordTransition($document, $toStatus, auth()->id());
            $document = $document->fresh(['items.product', 'parties', 'branch', 'warehouse']);

            if ($this->statusDefinitions->affectsStock(EntityType::ServiceOrder, $toStatus)
                && ! $this->statusDefinitions->affectsStock(EntityType::ServiceOrder, $fromStatus)) {
                $this->deductStock($document);
            }

            $fiscalDocument = $this->statusDefinitions->affectsFinancial(EntityType::ServiceOrder, $toStatus)
                && ! $this->statusDefinitions->affectsFinancial(EntityType::ServiceOrder, $fromStatus)
                ? $this->autoFiscalEmission->tryEmitForServiceOrder($document)
                : null;

            $this->postingService->postFromCommercialDocument(
                $document,
                fiscalDocument: $fiscalDocument,
                statusKey: $toStatus,
            );

            app(CockpitBroadcastService::class)->dispatchTab('os');

            return $document;
        });
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function availableTransitions(CommercialDocument $document): array
    {
        $this->assertServiceOrder($document);

        $fromStatus = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        $options = collect($this->statusDefinitions->optionsFor(EntityType::ServiceOrder))
            ->keyBy('value');

        return collect($this->moduleTargets($fromStatus))
            ->map(fn (string $value) => [
                'value' => $value,
                'label' => $options->get($value)['label'] ?? $value,
            ])
            ->values()
            ->all();
    }

    private function deductStock(CommercialDocument $document): void
    {
        $warehouseId = $document->warehouse_id;

        if ($warehouseId === null) {
            throw new InvalidArgumentException('Selecione o depósito para baixa de peças da O.S.');
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);

        foreach ($document->items as $item) {
            $product = $item->product;

            if (! $product || $product->is_service || ! ProductStockRules::hasSaleQuantityStock($product)) {
                continue;
            }

            $this->stockLedger->recordSaleExit(
                $product,
                $warehouse,
                (float) $item->quantity,
                $document,
                'Saída por O.S.',
                auth()->id(),
            );
        }
    }

    private function assertServiceOrder(CommercialDocument $document): void
    {
        if ($document->type !== CommercialDocumentType::ServiceOrder) {
            throw new InvalidArgumentException('Documento não é ordem de serviço.');
        }
    }

    /**
     * Transições: fonte única no módulo de situação (App\Support\Status\Modules).
     */
    /**
     * Nome da situação: o cadastrado em status_definitions, senão o da situação-base do módulo; null quando a
     * ordem de serviço não tem a situação.
     */
    private function statusLabel(string $status): ?string
    {
        $registered = $this->statusDefinitions->find(EntityType::ServiceOrder, $status)?->label;

        if (filled($registered)) {
            return (string) $registered;
        }

        return $this->module()->baseState($status)?->label;
    }

    private function module(): StatusModuleDefinition
    {
        return app(StatusModuleRegistry::class)->for(EntityType::ServiceOrder);
    }

    /**
     * Estados base de destino que o usuário pode escolher a partir do estado atual.
     *
     * @return list<string>
     */
    private function moduleTargets(string $fromStatus): array
    {
        $from = $this->module()->baseState($fromStatus);

        return collect($this->module()->baseStates())
            ->filter(fn (BaseState $base) => $from !== null && $base->key !== $fromStatus
                && $from->allowsTransitionTo($base->key) && ! $base->isSystemOnly())
            ->map(fn (BaseState $base) => $base->key)
            ->values()
            ->all();
    }
}
