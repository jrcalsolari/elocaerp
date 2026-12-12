<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Notifications\DomainNotificationDispatcher;
use App\Services\Operation\SaleBillingService;
use App\Services\Status\StatusDefinitionService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CommercialDocumentStatusService
{
    /** @var array<string, array<int, string>> */
    private const TRANSITIONS = [
        CommercialDocumentStatus::Draft->value => [
            CommercialDocumentStatus::Pending->value,
            CommercialDocumentStatus::Approved->value,
            CommercialDocumentStatus::Cancelled->value,
        ],
        CommercialDocumentStatus::Pending->value => [
            CommercialDocumentStatus::Approved->value,
            CommercialDocumentStatus::Cancelled->value,
        ],
        CommercialDocumentStatus::Approved->value => [
            CommercialDocumentStatus::Completed->value,
            CommercialDocumentStatus::Cancelled->value,
        ],
        CommercialDocumentStatus::Completed->value => [
            CommercialDocumentStatus::Cancelled->value,
        ],
    ];

    public function __construct(
        private readonly StatusDefinitionService $statusDefinitions,
        private readonly FinancialDocumentPostingService $postingService,
    ) {}

    public function transition(CommercialDocument $document, string $toStatus): CommercialDocument
    {
        $fromStatus = $document->status instanceof CommercialDocumentStatus
            ? $document->status->value
            : (string) $document->status;

        if ($fromStatus === $toStatus) {
            return $document;
        }

        if (! in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true)) {
            throw new InvalidArgumentException("Transição não permitida: {$fromStatus} → {$toStatus}");
        }

        if ($this->statusDefinitions->blocksEditing(EntityType::CommercialDocument, $fromStatus)) {
            throw new InvalidArgumentException('Documento bloqueado para edição nesta situação.');
        }

        return DB::transaction(function () use ($document, $toStatus) {
            $document->update(['status' => $toStatus]);
            $document = $document->fresh(['items', 'parties', 'branch']);

            $fiscalDocument = null;
            if ($document->type === CommercialDocumentType::Sale
                && $toStatus === CommercialDocumentStatus::Approved->value) {
                $fiscalDocument = app(SaleBillingService::class)->tryAutoFiscalOnApproval($document);
            }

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
        $targets = self::TRANSITIONS[$fromStatus] ?? [];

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
}
