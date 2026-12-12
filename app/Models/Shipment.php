<?php

namespace App\Models;

use App\Enums\CommercialDocumentType;
use App\Models\Concerns\OperationalCommercialDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shipment extends CommercialDocument
{
    use OperationalCommercialDocument;

    protected $table = 'commercial_documents';

    protected $appends = ['shipped_at'];

    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('shipment', function (Builder $query) {
            $query->where('type', CommercialDocumentType::Shipment->value);
        });

        static::creating(function (self $model) {
            $model->type = CommercialDocumentType::Shipment;
        });
    }

    /**
     * Envios que já tiraram o equipamento do pátio.
     * Rascunho, pendente e agendado ainda não contam como saída.
     */
    public function scopePhysicallyDispatched(Builder $query): Builder
    {
        return $query->whereIn('status', ['shipped', 'in_transit', 'delivered', 'completed']);
    }

    /** @deprecated Use occurred_at */
    public function getShippedAtAttribute(): mixed
    {
        return $this->occurred_at;
    }

    /** @deprecated Use occurred_at */
    public function setShippedAtAttribute(mixed $value): void
    {
        $this->attributes['occurred_at'] = $value;
    }

    public function items(): HasMany
    {
        return $this->hasMany(CommercialDocumentItem::class, 'commercial_document_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class, 'predecessor_id');
    }
}
