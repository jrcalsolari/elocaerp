<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxRegimeSetting extends Model
{
    protected $fillable = [
        'branch_id', 'regime', 'transition_year',
        'legacy_percent', 'reform_percent', 'settings',
    ];

    protected function casts(): array
    {
        return [
            'legacy_percent' => 'decimal:2',
            'reform_percent' => 'decimal:2',
            'settings' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
