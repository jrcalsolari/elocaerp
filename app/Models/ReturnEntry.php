<?php

namespace App\Models;

use App\Enums\CommercialDocumentType;
use App\Models\Concerns\OperationalCommercialDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReturnEntry extends CommercialDocument
{
    use OperationalCommercialDocument;

    protected $table = 'commercial_documents';

    protected $appends = ['returned_at'];

    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('return', function (Builder $query) {
            $query->where('type', CommercialDocumentType::RentalReturn->value);
        });

        static::creating(function (self $model) {
            $model->type = CommercialDocumentType::RentalReturn;
        });

        static::saving(function (self $model) {
            if (array_key_exists('parent_id', $model->attributes) && ! array_key_exists('predecessor_id', $model->attributes)) {
                $model->attributes['predecessor_id'] = $model->attributes['parent_id'];
                unset($model->attributes['parent_id']);
            }
        });
    }

    /**
     * Retornos em que o equipamento já entrou de volta.
     * Agendado e pendente ainda estão com o cliente.
     */
    public function scopePhysicallyReceived(Builder $query): Builder
    {
        return $query->whereIn('status', ['received', 'in_inspection', 'completed']);
    }

    /** @deprecated Use predecessor_id */
    public function getShipmentIdAttribute(): ?string
    {
        return $this->predecessor_id;
    }

    /** @deprecated Use predecessor_id */
    public function setShipmentIdAttribute(?string $value): void
    {
        $this->attributes['predecessor_id'] = $value;
    }

    /** @deprecated Use occurred_at */
    public function getReturnedAtAttribute(): mixed
    {
        return $this->occurred_at;
    }

    /** @deprecated Use occurred_at */
    public function setReturnedAtAttribute(mixed $value): void
    {
        $this->attributes['occurred_at'] = $value;
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'predecessor_id');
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
