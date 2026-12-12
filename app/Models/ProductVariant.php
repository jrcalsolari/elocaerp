<?php

namespace App\Models;

use App\Support\UniqueKeyNormalizer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'product_id',
        'sku',
        'sku_key',
        'name',
        'attributes',
        'sale_price',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'sale_price' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProductVariant $variant) {
            if ($variant->isDirty('sku')) {
                $variant->sku_key = UniqueKeyNormalizer::normalizeSku($variant->sku);
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
