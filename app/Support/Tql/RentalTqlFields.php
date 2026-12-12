<?php

namespace App\Support\Tql;

use App\Enums\CommercialDocumentType;

class RentalTqlFields
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return CommercialDocumentTqlFields::forListContext(CommercialDocumentType::Rental);
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return CommercialDocumentTqlFields::labelsForListContext(CommercialDocumentType::Rental);
    }
}
