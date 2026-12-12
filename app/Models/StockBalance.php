<?php

namespace App\Models;

use App\Models\Concerns\BroadcastsAvailabilityChanges;
use App\Models\Concerns\ScopesByWarehouseAccess;
use App\Support\ProductStockRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    use BroadcastsAvailabilityChanges;
    use ScopesByWarehouseAccess;

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'quantity',
        'reserved_quantity',
    ];

    protected $appends = [
        'available',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'reserved_quantity' => 'decimal:4',
        ];
    }

    /**
     * Disponível = saldo físico − reservado (mesmo critério do relatório e da posição).
     */
    protected function available(): Attribute
    {
        return Attribute::get(fn (): float => (float) $this->quantity - (float) $this->reserved_quantity);
    }

    /**
     * @param  Builder<StockBalance>  $query
     * @return Builder<StockBalance>
     */
    public function scopeForSaleQuantity(Builder $query): Builder
    {
        return $query->whereHas(
            'product',
            fn (Builder $product) => ProductStockRules::constrainSaleQuantityStock($product),
        );
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
