<?php

namespace App\Support\Status\Modules;

use App\Enums\CommercialDocumentType;
use App\Support\Status\AbstractStatusModule;
use Illuminate\Database\Query\Builder;

/**
 * Módulos cujos registros moram em commercial_documents (STI por type).
 * O tipo de documento → módulo vem de CommercialDocumentType::statusEntityType().
 */
abstract class CommercialDocumentBackedStatusModule extends AbstractStatusModule
{
    public function recordTable(): ?string
    {
        return 'commercial_documents';
    }

    public function scopeRecords(Builder $query): Builder
    {
        return $this->scopeCommercialTypes($query, $this->documentTypes());
    }

    /**
     * @return list<string>
     */
    public function documentTypes(): array
    {
        return collect(CommercialDocumentType::cases())
            ->filter(fn (CommercialDocumentType $type) => $type->statusEntityType() === $this->entityType())
            ->map(fn (CommercialDocumentType $type) => $type->value)
            ->values()
            ->all();
    }

    public function group(): string
    {
        return self::GROUP_COMMERCIAL;
    }
}
