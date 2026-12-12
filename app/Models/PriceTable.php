<?php

namespace App\Models;

use App\Enums\PriceTablePurpose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class PriceTable extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'name',
        'purpose',
        'currency',
        'active',
        'is_default',
        'valid_from',
        'valid_until',
        'period_brackets',
    ];

    protected function casts(): array
    {
        return [
            'purpose' => PriceTablePurpose::class,
            'active' => 'boolean',
            'is_default' => 'boolean',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'period_brackets' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });

        static::saved(function (self $table) {
            if ($table->is_default) {
                static::query()
                    ->where('id', '!=', $table->id)
                    ->where('purpose', $table->purpose)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeForPurpose(Builder $query, PriceTablePurpose $purpose): Builder
    {
        return $query->where('purpose', $purpose);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceTableItem::class);
    }
}
