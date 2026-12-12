<?php

namespace App\Support\Tql;

use App\Enums\CommercialDocumentType;

class ServiceOrderTqlFields
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return array_merge(
            CommercialDocumentTqlFields::forListContext(CommercialDocumentType::ServiceOrder),
            [
                'priority' => ['column' => 'priority', 'kind' => 'select'],
                'entry_at' => ['column' => 'entry_at', 'kind' => 'date'],
                'due_at' => ['column' => 'due_at', 'kind' => 'date'],
            ],
        );
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return array_merge(
            CommercialDocumentTqlFields::labelsForListContext(CommercialDocumentType::ServiceOrder),
            [
                'priority' => 'Prioridade',
                'entry_at' => 'Entrada',
                'due_at' => 'Saída',
            ],
        );
    }
}
