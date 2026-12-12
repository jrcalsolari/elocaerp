<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetMeter extends Model
{
    protected $fillable = [
        'asset_id',
        'meter_type',
        'value',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'read_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
