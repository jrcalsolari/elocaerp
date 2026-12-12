<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;

final class AutomationRunSubjectPresenter
{
    /**
     * @return array{label: string, route_name: string, modal_type: ?string, record_id: string, link_mode: string}|null
     */
    public static function forRun(?string $subjectType, ?string $subjectId): ?array
    {
        if (! filled($subjectId) || ! filled($subjectType)) {
            return null;
        }

        if ($subjectType === FinancialTitle::class) {
            return self::financialTitle($subjectId);
        }

        if ($subjectType === FiscalDocument::class) {
            return self::fiscalDocument($subjectId);
        }

        if ($subjectType === CommercialDocument::class) {
            return self::commercialDocument($subjectId);
        }

        return null;
    }

    /**
     * @return array{label: string, route_name: string, modal_type: ?string, record_id: string, link_mode: string}|null
     */
    private static function fiscalDocument(string $subjectId): ?array
    {
        $fiscal = FiscalDocument::query()->find($subjectId);
        if ($fiscal === null) {
            return null;
        }

        $number = $fiscal->number ?? $fiscal->id;
        $label = "NF-e {$number}";

        return [
            'label' => $label,
            'route_name' => 'fiscal.documents.index',
            'modal_type' => 'show-fiscal',
            'record_id' => $fiscal->id,
            'link_mode' => 'workspace_modal',
        ];
    }

    /**
     * @return array{label: string, route_name: string, modal_type: ?string, record_id: string, link_mode: string}|null
     */
    private static function financialTitle(string $subjectId): ?array
    {
        $title = FinancialTitle::query()->with('partner:id,name')->find($subjectId);
        if ($title === null) {
            return null;
        }

        $payable = $title->type === FinancialTitleType::Payable;
        $number = $title->description ?: $title->uuid ?? $title->id;
        $partner = $title->partner?->name;
        $label = $partner
            ? sprintf('%s · %s', $number, $partner)
            : (string) $number;

        return [
            'label' => $label,
            'route_name' => $payable ? 'financial.titles.payable' : 'financial.titles.receivable',
            'modal_type' => 'show-title',
            'record_id' => $title->id,
            'link_mode' => 'workspace_modal',
        ];
    }

    /**
     * @return array{label: string, route_name: string, modal_type: ?string, record_id: string, link_mode: string}|null
     */
    private static function commercialDocument(string $subjectId): ?array
    {
        $document = CommercialDocument::query()
            ->with('parties.partner:id,name')
            ->find($subjectId);

        if ($document === null) {
            return null;
        }

        $type = $document->type;
        $number = $document->number ?? $document->id;
        $partnerName = $document->parties->first()?->partner?->name;
        $typeLabel = $type?->label() ?? 'Documento';
        $label = $partnerName
            ? "{$typeLabel} {$number} · {$partnerName}"
            : "{$typeLabel} {$number}";

        if ($type === CommercialDocumentType::Ticket) {
            return [
                'label' => $label,
                'route_name' => 'operation.tickets.show',
                'modal_type' => null,
                'record_id' => $document->id,
                'link_mode' => 'route',
            ];
        }

        $mapping = match ($type) {
            CommercialDocumentType::Sale => ['route_name' => 'operation.sales.index', 'modal_type' => 'show-sale'],
            CommercialDocumentType::Quotation => ['route_name' => 'commercial.quotations.index', 'modal_type' => 'show-quotation'],
            CommercialDocumentType::Rental,
            CommercialDocumentType::Negotiation,
            CommercialDocumentType::Proposal => ['route_name' => 'commercial.rentals.index', 'modal_type' => 'show-rental'],
            CommercialDocumentType::ServiceOrder => ['route_name' => 'operation.service-orders.index', 'modal_type' => 'show-service-order'],
            CommercialDocumentType::PurchaseOrder => ['route_name' => 'operation.purchases.index', 'modal_type' => 'show-purchase'],
            CommercialDocumentType::PurchaseQuote => ['route_name' => 'operation.purchase-quotes.index', 'modal_type' => 'show-purchase-quote'],
            CommercialDocumentType::Reservation => ['route_name' => 'operation.commitments.index', 'modal_type' => 'show'],
            CommercialDocumentType::Shipment => ['route_name' => 'operation.shipments.index', 'modal_type' => 'show'],
            CommercialDocumentType::RentalReturn => ['route_name' => 'operation.rental-returns.index', 'modal_type' => 'show'],
            CommercialDocumentType::Inspection => ['route_name' => 'operation.inspections.index', 'modal_type' => 'show'],
            default => null,
        };

        if ($mapping === null) {
            return [
                'label' => $label,
                'route_name' => 'commercial.rentals.index',
                'modal_type' => null,
                'record_id' => $document->id,
                'link_mode' => 'workspace_modal',
            ];
        }

        return [
            'label' => $label,
            'route_name' => $mapping['route_name'],
            'modal_type' => $mapping['modal_type'],
            'record_id' => $document->id,
            'link_mode' => 'workspace_modal',
        ];
    }
}
