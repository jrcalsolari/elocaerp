<?php

namespace App\Services\Financial;

use App\Enums\FiscalDocumentType;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;

final class FinancialTitleFiscalService
{
    /**
     * @return list<array{id: string, type: string, number: string|null, issue_date: string|null}>
     */
    public function authorizedDocumentsForTitle(FinancialTitle $title): array
    {
        if (! $title->fiscal_document_id && ! $title->commercial_document_id) {
            return [];
        }

        return FiscalDocument::query()
            ->where('status', 'authorized')
            ->whereIn('type', [
                FiscalDocumentType::Nfse->value,
                FiscalDocumentType::Nfe->value,
                FiscalDocumentType::Nfce->value,
            ])
            ->where(function ($query) use ($title) {
                $hasCondition = false;

                if ($title->fiscal_document_id) {
                    $query->where('id', $title->fiscal_document_id);
                    $hasCondition = true;
                }

                if ($title->commercial_document_id) {
                    $method = $hasCondition ? 'orWhere' : 'where';
                    $query->{$method}('commercial_document_id', $title->commercial_document_id);
                }
            })
            ->orderBy('type')
            ->get(['id', 'type', 'number', 'issue_date'])
            ->unique('id')
            ->values()
            ->map(fn (FiscalDocument $document) => [
                'id' => $document->id,
                'type' => $document->type->value,
                'number' => $document->number,
                'issue_date' => $document->issue_date?->toDateString(),
            ])
            ->all();
    }
}
