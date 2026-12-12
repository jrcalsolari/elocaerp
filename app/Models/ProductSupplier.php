<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSupplier extends Model
{
    protected $fillable = [
        'product_id',
        'partner_id',
        'supplier_sku',
        'cost_price',
        'lead_time_days',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'is_primary' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
