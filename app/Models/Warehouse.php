<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Warehouse extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'branch_id',
        'name',
        'code',
        'active',
        'record_origin',
        'is_field_backpack',
        'field_technician_id',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'is_field_backpack' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Warehouse $warehouse) {
            if (empty($warehouse->uuid)) {
                $warehouse->uuid = (string) Str::uuid();
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function fieldTechnician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'field_technician_id');
    }
}
