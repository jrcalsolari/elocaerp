<?php

namespace App\Models;

use App\Enums\CommercialDocumentType;
use App\Models\Concerns\BroadcastsAvailabilityChanges;
use App\Models\Concerns\OperationalCommercialDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalCommitment extends CommercialDocument
{
    use BroadcastsAvailabilityChanges;
    use OperationalCommercialDocument;

    protected $table = 'commercial_documents';

    protected $appends = [
        'quantity',
    ];

    /**
     * Aceita os nomes legados `product_id` e `quantity`; os mutators gravam nas colunas unificadas.
     */
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->mergeFillable(['product_id', 'quantity']);

        parent::__construct($attributes);
    }

    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('reservation', function (Builder $query) {
            $query->where('type', CommercialDocumentType::Reservation->value);
        });

        static::creating(function (self $model) {
            $model->type = CommercialDocumentType::Reservation;
        });
    }

    /** @deprecated Use reservation_product_id */
    protected function productId(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value, array $attributes) => $attributes['reservation_product_id'] ?? null,
            set: fn (?string $value) => ['reservation_product_id' => $value],
        );
    }

    /** @deprecated Use operational_quantity */
    protected function quantity(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value, array $attributes) => $attributes['operational_quantity'] ?? null,
            set: fn (?string $value) => ['operational_quantity' => $value],
        );
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'reservation_product_id');
    }

    public function commercialDocument(): BelongsTo
    {
        return $this->originDocument();
    }
}
