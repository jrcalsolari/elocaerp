<?php

namespace App\Support\Tql;

use App\Enums\CommercialDocumentType;

class SaleReturnTqlFields
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return CommercialDocumentTqlFields::forListContext(CommercialDocumentType::SaleReturn);
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return CommercialDocumentTqlFields::labelsForListContext(CommercialDocumentType::SaleReturn);
    }
}
