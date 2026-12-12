<?php

namespace App\Models;

use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Models\Concerns\ScopesByBranchAccess;
use App\Models\Concerns\ScopesByWarehouseAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class StockMovement extends Model
{
    use ScopesByBranchAccess;
    use ScopesByWarehouseAccess;

    protected $fillable = [
        'uuid',
        'track',
        'product_id',
        'asset_id',
        'warehouse_id',
        'branch_id',
        'destination_warehouse_id',
        'destination_branch_id',
        'type',
        'quantity',
        'balance_after',
        'reference_type',
        'reference_id',
        'notes',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'track' => StockMovementTrack::class,
            'type' => StockMovementType::class,
            'quantity' => 'decimal:4',
            'balance_after' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (StockMovement $movement) {
            if (empty($movement->uuid)) {
                $movement->uuid = (string) Str::uuid();
            }

            if (empty($movement->track)) {
                $movement->track = StockMovementTrack::Sale;
            }
        });
    }

    public function scopeTransfers(Builder $query): Builder
    {
        return $query->where('type', StockMovementType::TransferOut);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function destinationWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'destination_warehouse_id');
    }

    public function destinationBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'destination_branch_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
