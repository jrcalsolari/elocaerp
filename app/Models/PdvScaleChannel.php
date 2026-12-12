<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PdvScaleChannel extends Model
{
    protected $fillable = [
        'pdv_scale_id',
        'branch_id',
        'port',
        'baud_rate',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function scale(): BelongsTo
    {
        return $this->belongsTo(PdvScale::class, 'pdv_scale_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
