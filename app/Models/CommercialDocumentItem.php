<?php

namespace App\Models;

use App\Enums\CommercialItemIntent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommercialDocumentItem extends Model
{
    protected $fillable = [
        'commercial_document_id',
        'product_id',
        'product_variant_id',
        'description',
        'commercial_intent',
        'quantity',
        'reserved_quantity',
        'shortage_quantity',
        'unit_price',
        'discount',
        'total',
        'sort_order',
        'asset_id',
        'condition',
    ];

    protected function casts(): array
    {
        return [
            'commercial_intent' => CommercialItemIntent::class,
            'quantity' => 'decimal:4',
            'reserved_quantity' => 'decimal:4',
            'shortage_quantity' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'commercial_document_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
