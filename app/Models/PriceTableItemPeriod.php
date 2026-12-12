<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceTableItemPeriod extends Model
{
    protected $fillable = [
        'price_table_item_id',
        'up_to_days',
        'unit_price',
    ];

    protected function casts(): array
    {
        return [
            'up_to_days' => 'integer',
            'unit_price' => 'decimal:2',
        ];
    }

    public function priceTableItem(): BelongsTo
    {
        return $this->belongsTo(PriceTableItem::class);
    }
}
