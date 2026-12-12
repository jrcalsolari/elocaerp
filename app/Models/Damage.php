<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Damage extends Model
{
    protected $fillable = [
        'inspection_id',
        'asset_id',
        'severity',
        'description',
        'estimated_cost',
    ];

    protected function casts(): array
    {
        return [
            'estimated_cost' => 'decimal:2',
        ];
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }
}
