<?php

namespace App\Support\Tql;

use App\Enums\CommercialDocumentType;

final class ListCommercialDocumentTqlFields
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(CommercialDocumentType $type): array
    {
        return match ($type) {
            CommercialDocumentType::Sale => SaleTqlFields::definitions(),
            CommercialDocumentType::PurchaseOrder => PurchaseOrderTqlFields::definitions(),
            CommercialDocumentType::PurchaseQuote => PurchaseQuoteTqlFields::definitions(),
            CommercialDocumentType::SaleReturn => SaleReturnTqlFields::definitions(),
            CommercialDocumentType::ServiceOrder => ServiceOrderTqlFields::definitions(),
            CommercialDocumentType::Ticket => TicketTqlFields::definitions(),
            CommercialDocumentType::Rental => RentalTqlFields::definitions(),
            default => CommercialDocumentTqlFields::forListContext($type),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function labels(CommercialDocumentType $type): array
    {
        return match ($type) {
            CommercialDocumentType::Sale => SaleTqlFields::labels(),
            CommercialDocumentType::PurchaseOrder => PurchaseOrderTqlFields::labels(),
            CommercialDocumentType::PurchaseQuote => PurchaseQuoteTqlFields::labels(),
            CommercialDocumentType::SaleReturn => SaleReturnTqlFields::labels(),
            CommercialDocumentType::ServiceOrder => ServiceOrderTqlFields::labels(),
            CommercialDocumentType::Ticket => TicketTqlFields::labels(),
            CommercialDocumentType::Rental => RentalTqlFields::labels(),
            default => CommercialDocumentTqlFields::labelsForListContext($type),
        };
    }
}
