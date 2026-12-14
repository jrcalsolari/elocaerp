<?php

namespace App\Models;

use App\Enums\AssetCondition;
use App\Models\Concerns\BroadcastsAvailabilityChanges;
use App\Models\Concerns\HasStatusDefinition;
use App\Models\Concerns\ScopesByBranchAccess;
use App\Models\Concerns\ScopesByWarehouseAccess;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Asset extends Model
{
    use BroadcastsAvailabilityChanges;
    use HasStatusDefinition;
    use LogsActivity;
    use ScopesByBranchAccess;
    use ScopesByWarehouseAccess;
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'product_id',
        'asset_type_id',
        'serial_number',
        'asset_tag',
        'asset_tag_key',
        'status',
        'manufacturer',
        'model',
        'manufactured_year',
        'purchased_at',
        'purchase_value',
        'supplier_id',
        'entry_invoice',
        'in_service_at',
        'warranty_months',
        'warranty_until',
        'indemnity_value',
        'condition',
        'warehouse_id',
        'branch_id',
        'location_notes',
        'responsible_user_id',
        'notes',
        'sold_at',
        'custom_fields',
        'type_attributes',
        'is_company_owned',
        'field_fleet_enabled',
    ];

    protected function casts(): array
    {
        return [
            'condition' => AssetCondition::class,
            'purchased_at' => 'date',
            'in_service_at' => 'date',
            'warranty_until' => 'date',
            'sold_at' => 'datetime',
            'purchase_value' => 'decimal:2',
            'indemnity_value' => 'decimal:2',
            'custom_fields' => 'array',
            'type_attributes' => 'array',
            'is_company_owned' => 'boolean',
            'field_fleet_enabled' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Asset>  $query
     * @return Builder<Asset>
     */
    public function scopeRentableForRental($query)
    {
        return $query->where(function ($builder) {
            $builder->where('is_company_owned', false)->orWhereNull('is_company_owned');
        });
    }

    protected static function booted(): void
    {
        static::creating(function (Asset $asset) {
            if (empty($asset->uuid)) {
                $asset->uuid = (string) Str::uuid();
            }
        });

        static::saving(function (Asset $asset) {
            if ($asset->isDirty('asset_tag')) {
                $asset->asset_tag_key = UniqueKeyNormalizer::normalizeAssetTag($asset->asset_tag);
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function assetType(): BelongsTo
    {
        return $this->belongsTo(AssetType::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'supplier_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function meters(): HasMany
    {
        return $this->hasMany(AssetMeter::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Histórico de alterações dos campos de negócio (usado pelo "Explicar histórico" do copiloto).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'condition', 'warehouse_id', 'branch_id', 'purchase_value', 'responsible_user_id', 'location_notes', 'sold_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
