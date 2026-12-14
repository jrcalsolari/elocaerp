<?php

namespace App\Models;

use App\Enums\ControlMode;
use App\Enums\RecordOrigin;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasStatusDefinition;
use App\Models\Concerns\PurgesExclusiveChildrenOnSoftDelete;
use App\Support\ProductStockRules;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Product extends Model
{
    use HasAttachments;
    use HasStatusDefinition;
    use LogsActivity;
    use PurgesExclusiveChildrenOnSoftDelete;
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'sku',
        'sku_key',
        'name',
        'description',
        'control_mode',
        'category_id',
        'default_tax_group_id',
        'service_activity_id',
        'status',
        'record_origin',
        'unit',
        'sale_unit',
        'unit_conversion_factor',
        'gtin',
        'gtin_key',
        'ncm_id',
        'cest',
        'origin',
        'fci',
        'tax_benefit_code',
        'weight',
        'height',
        'width',
        'length',
        'stock_min',
        'stock_max',
        'sale_price',
        'cost_price',
        'accessory_cost',
        'other_costs',
        'commission_percent',
        'is_service',
        'field_catalog',
        'tracks_stock',
        'enable_nf',
        'has_variations',
        'has_composition',
        'sold_separately',
        'pdv_enabled',
        'rental_enabled',
        'sale_enabled',
        'civil_construction',
        'iss_rate',
        'pis_rate',
        'cofins_rate',
        'csll_rate',
        'ir_rate',
        'inss_rate',
        'custom_fields',
    ];

    protected function casts(): array
    {
        return [
            'control_mode' => ControlMode::class,
            'record_origin' => RecordOrigin::class,
            'sale_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'accessory_cost' => 'decimal:2',
            'other_costs' => 'decimal:2',
            'commission_percent' => 'decimal:2',
            'weight' => 'decimal:4',
            'height' => 'decimal:4',
            'width' => 'decimal:4',
            'length' => 'decimal:4',
            'stock_min' => 'decimal:4',
            'stock_max' => 'decimal:4',
            'unit_conversion_factor' => 'decimal:6',
            'iss_rate' => 'decimal:4',
            'pis_rate' => 'decimal:4',
            'cofins_rate' => 'decimal:4',
            'csll_rate' => 'decimal:4',
            'ir_rate' => 'decimal:4',
            'inss_rate' => 'decimal:4',
            'is_service' => 'boolean',
            'field_catalog' => 'boolean',
            'tracks_stock' => 'boolean',
            'enable_nf' => 'boolean',
            'has_variations' => 'boolean',
            'has_composition' => 'boolean',
            'sold_separately' => 'boolean',
            'pdv_enabled' => 'boolean',
            'rental_enabled' => 'boolean',
            'sale_enabled' => 'boolean',
            'civil_construction' => 'boolean',
            'custom_fields' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->uuid)) {
                $product->uuid = (string) Str::uuid();
            }
        });

        static::saving(function (Product $product) {
            if ($product->isDirty('sku')) {
                $product->sku_key = UniqueKeyNormalizer::normalizeSku($product->sku);
            }

            if ($product->isDirty('gtin')) {
                $product->gtin_key = UniqueKeyNormalizer::normalizeGtin($product->gtin);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function defaultTaxGroup(): BelongsTo
    {
        return $this->belongsTo(TaxGroup::class, 'default_tax_group_id');
    }

    public function serviceActivity(): BelongsTo
    {
        return $this->belongsTo(ServiceActivity::class);
    }

    public function ncm(): BelongsTo
    {
        return $this->belongsTo(Ncm::class)->withTrashed();
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(ProductSupplier::class);
    }

    public function bomItems(): HasMany
    {
        return $this->hasMany(ProductBomItem::class);
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function tracksPhysicalStock(): bool
    {
        return ProductStockRules::tracksPhysicalStock($this);
    }

    public function scopeCatalogProducts($query)
    {
        return $query->where('is_service', false);
    }

    public function scopeCatalogServices($query)
    {
        return $query->where('is_service', true);
    }

    protected function exclusiveChildRelations(): array
    {
        return ['variants', 'suppliers', 'bomItems', 'attachments', 'comments'];
    }
}
