<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class FiscalInterstateRate extends Model
{
    protected $connection = 'central';

    protected $fillable = [
        'origin_state',
        'dest_state',
        'rate_percent',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'rate_percent' => 'decimal:4',
            'active' => 'boolean',
        ];
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';
        $needle = mb_strtolower($term);
        $codes = [];

        foreach (config('locerp.brazilian_states', []) as $code => $label) {
            if (strcasecmp((string) $code, $term) === 0 || str_contains(mb_strtolower((string) $label), $needle)) {
                $codes[] = $code;
            }
        }

        return $query->where(function (Builder $builder) use ($like, $codes) {
            $builder->where('origin_state', 'like', $like)
                ->orWhere('dest_state', 'like', $like);

            if ($codes !== []) {
                $builder->orWhereIn('origin_state', $codes)
                    ->orWhereIn('dest_state', $codes);
            }
        });
    }
}
