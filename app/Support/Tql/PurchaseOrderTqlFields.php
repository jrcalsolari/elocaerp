<?php

namespace App\Support\Tql;

use App\Enums\CommercialDocumentType;

class PurchaseOrderTqlFields
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return CommercialDocumentTqlFields::forListContext(CommercialDocumentType::PurchaseOrder);
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return CommercialDocumentTqlFields::labelsForListContext(CommercialDocumentType::PurchaseOrder);
    }
}
