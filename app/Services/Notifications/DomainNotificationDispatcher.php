<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Automation\AgentDomainEventBridge;
use App\Services\Automation\AgentTriggerService;

final class DomainNotificationDispatcher
{
    public function __construct(
        private readonly UserNotifier $notifier,
        private readonly AgentDomainEventBridge $agentEvents,
    ) {}

    public function commercialDocumentStatusChanged(CommercialDocument $document, string $toStatus): void
    {
        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::from((string) $document->type);

        if ($toStatus === 'approved') {
            match ($type) {
                CommercialDocumentType::Quotation => $this->notifier->dispatch(
                    'commercial.quotation.approved',
                    'Orçamento aprovado',
                    $this->documentLabel($document),
                    route('commercial.quotations.index'),
                    $this->causerId(),
                ),
                CommercialDocumentType::Sale => $this->notifier->dispatch(
                    'commercial.sale.approved',
                    'Venda aprovada',
                    $this->documentLabel($document),
                    route('operation.sales.index'),
                    $this->causerId(),
                ),
                CommercialDocumentType::Rental => $this->notifier->dispatch(
                    'commercial.rental.approved',
                    'Locação aprovada',
                    $this->documentLabel($document),
                    route('commercial.rentals.index'),
                    $this->causerId(),
                ),
                default => null,
            };

            match ($type) {
                CommercialDocumentType::Sale => $this->agentEvents->fire('commercial.sale.approved', $document),
                CommercialDocumentType::Rental => $this->agentEvents->fire('commercial.rental.approved', $document),
                default => null,
            };

            return;
        }

        if ($toStatus === 'completed') {
            match ($type) {
                CommercialDocumentType::Sale => $this->notifier->dispatch(
                    'commercial.sale.invoiced',
                    'Venda faturada',
                    $this->documentLabel($document),
                    route('operation.sales.index'),
                    $this->causerId(),
                ),
                CommercialDocumentType::Rental => $this->notifier->dispatch(
                    'commercial.rental.invoiced',
                    'Locação faturada',
                    $this->documentLabel($document),
                    route('commercial.rentals.index'),
                    $this->causerId(),
                ),
                default => null,
            };
        }
    }

    public function rentalStatusChanged(CommercialDocument $document, string $toStatus): void
    {
        if ($toStatus === 'approved') {
            $this->notifier->dispatch(
                'commercial.rental.approved',
                'Locação aprovada',
                $this->documentLabel($document),
                route('commercial.rentals.index'),
                $this->causerId(),
            );
        }
    }

    public function shipmentCreated(Shipment $shipment): void
    {
        $this->notifier->dispatch(
            'operation.shipment.created',
            'Envio registrado',
            $shipment->number ? "Envio {$shipment->number}" : 'Novo envio operacional.',
            route('operation.shipments.index'),
            $this->causerId(),
        );
    }

    public function rentalReturnCreated(ReturnEntry $return): void
    {
        $this->notifier->dispatch(
            'operation.rental_return.created',
            'Retorno de locação registrado',
            $return->number ? "Retorno {$return->number}" : 'Retorno de locação registrado.',
            route('operation.rental-returns.index'),
            $this->causerId(),
        );

        $this->agentEvents->fire('operation.rental_return.created', $return);
    }

    public function financialTitleSettled(FinancialTitle $title): void
    {
        $this->notifier->dispatch(
            'financial.title.settled',
            'Título quitado',
            $title->description ?: 'Título financeiro quitado.',
            route('financial.titles.index'),
            $this->causerId(),
        );
    }

    public function fiscalDocumentAuthorized(FiscalDocument $document): void
    {
        $this->notifier->dispatch(
            'fiscal.document.authorized',
            'Documento fiscal autorizado',
            $document->number ? "NF {$document->number}" : 'Documento fiscal autorizado.',
            route('fiscal.documents.index'),
            $this->causerId(),
        );
    }

    public function fiscalDocumentRejected(FiscalDocument $document): void
    {
        $number = $document->number ? "NF {$document->number}" : 'Documento fiscal';
        $detail = trim((string) $document->status_message);
        $body = $detail !== '' ? "{$number}: {$detail}" : "{$number} rejeitada";

        $this->notifier->dispatch(
            'fiscal.document.rejected',
            'Nota fiscal rejeitada',
            $body,
            route('fiscal.documents.index'),
            $this->causerId(),
        );

        app(AgentTriggerService::class)->dispatchEntityEvent('fiscal.document.rejected', $document);
    }

    public function financialTitleOverdue(FinancialTitle $title): void
    {
        $this->notifier->dispatch(
            'financial.title.overdue',
            'Título vencido',
            $title->description ?: 'Título financeiro em atraso.',
            route('financial.titles.index'),
            $this->causerId(),
        );
    }

    private function causerId(): ?string
    {
        return auth()->id();
    }

    private function documentLabel(CommercialDocument $document): string
    {
        if ($document->number) {
            return "Documento {$document->number}";
        }

        return 'Documento comercial atualizado.';
    }
}
