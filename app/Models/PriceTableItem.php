<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceTableItem extends Model
{
    protected $fillable = [
        'price_table_id',
        'product_id',
        'product_variant_id',
        'unit_price',
        'min_quantity',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'min_quantity' => 'decimal:4',
        ];
    }

    public function priceTable(): BelongsTo
    {
        return $this->belongsTo(PriceTable::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function periods(): HasMany
    {
        return $this->hasMany(PriceTableItemPeriod::class)->orderBy('up_to_days');
    }
}
