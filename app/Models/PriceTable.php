<?php

namespace App\Models;

use App\Enums\PriceTablePurpose;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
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

    /**
     * @var list<string>
     */
    protected $hidden = [
        'active_name_key',
    ];

    public const VALIDITY_CURRENT = 'current';

    public const VALIDITY_EXPIRED = 'expired';

    public const VALIDITY_UPCOMING = 'upcoming';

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

    /**
     * Vigente na data: `valid_from <= data <= valid_until` (limite nulo = sem limite).
     */
    public function scopeValidOn(Builder $query, CarbonInterface|string|null $date = null): Builder
    {
        $day = self::dayString($date);

        return $query
            ->where(fn (Builder $from) => $from->whereNull('valid_from')->orWhereDate('valid_from', '<=', $day))
            ->where(fn (Builder $until) => $until->whereNull('valid_until')->orWhereDate('valid_until', '>=', $day));
    }

    public function isValidOn(CarbonInterface|string|null $date = null): bool
    {
        return $this->validityStatus($date) === self::VALIDITY_CURRENT;
    }

    /**
     * @return 'current'|'expired'|'upcoming'
     */
    public function validityStatus(CarbonInterface|string|null $date = null): string
    {
        $day = self::dayString($date);

        if ($this->valid_from !== null && $this->valid_from->toDateString() > $day) {
            return self::VALIDITY_UPCOMING;
        }

        if ($this->valid_until !== null && $this->valid_until->toDateString() < $day) {
            return self::VALIDITY_EXPIRED;
        }

        return self::VALIDITY_CURRENT;
    }

    private static function dayString(CarbonInterface|string|null $date): string
    {
        if ($date instanceof CarbonInterface) {
            return $date->toDateString();
        }

        return $date !== null && $date !== '' ? Carbon::parse($date)->toDateString() : now()->toDateString();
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
