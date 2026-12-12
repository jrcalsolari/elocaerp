<?php

namespace App\Models;

/**
 * @deprecated Use CommercialDocumentItem on Shipment::items()
 */
class ShipmentItem extends CommercialDocumentItem
{
    /** @deprecated Use commercial_document_id */
    public function getMovementIdAttribute(): ?string
    {
        return $this->commercial_document_id;
    }

    /** @deprecated Use commercial_document_id */
    public function setMovementIdAttribute(?string $value): void
    {
        $this->commercial_document_id = $value;
    }
}
