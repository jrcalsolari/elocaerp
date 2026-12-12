<?php

namespace App\Support\Financial;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;

final class FinancialTitleRelatedDocuments
{
    /**
     * @return list<array{id: string, number: string|null, type: string, label: string}>
     */
    public static function forTitle(FinancialTitle $title): array
    {
        $document = $title->commercialDocument;

        if (! $document instanceof CommercialDocument) {
            return [];
        }

        if ($document->type !== CommercialDocumentType::SaleReturn) {
            return [];
        }

        $links = [];

        $sourceSale = $document->relationLoaded('parent')
            ? $document->parent
            : $document->parent()->first(['id', 'number', 'type']);

        if ($sourceSale instanceof CommercialDocument) {
            $links[] = [
                'id' => $sourceSale->id,
                'number' => $sourceSale->number,
                'type' => $sourceSale->type instanceof \BackedEnum
                    ? $sourceSale->type->value
                    : (string) $sourceSale->type,
                'label' => 'Visualizar venda relacionada',
            ];
        }

        $links[] = [
            'id' => $document->id,
            'number' => $document->number,
            'type' => CommercialDocumentType::SaleReturn->value,
            'label' => 'Visualizar devolução relacionada',
        ];

        return $links;
    }
}
