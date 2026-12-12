<?php

namespace App\Support\Tql;

use App\Enums\CommercialDocumentType;
use App\Enums\TicketStatus;

class TicketTqlFields
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        $fields = CommercialDocumentTqlFields::forListContext(CommercialDocumentType::Ticket);

        $fields['status'] = [
            'column' => 'status',
            'kind' => 'select',
            'values' => collect(TicketStatus::cases())
                ->map(fn (TicketStatus $status) => ['id' => $status->value, 'name' => $status->label()])
                ->values()
                ->all(),
        ];

        unset($fields['subtotal'], $fields['discount'], $fields['total'], $fields['sales_channel'], $fields['price_table']);

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = CommercialDocumentTqlFields::labelsForListContext(CommercialDocumentType::Ticket);
        $labels['status'] = 'Situação';
        $labels['issue_date'] = 'Aberto em';

        unset($labels['subtotal'], $labels['discount'], $labels['total'], $labels['sales_channel'], $labels['price_table']);

        return $labels;
    }
}
