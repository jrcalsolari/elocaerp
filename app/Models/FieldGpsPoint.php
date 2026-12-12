<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldGpsPoint extends Model
{
    protected $fillable = [
        'field_technician_id',
        'latitude',
        'longitude',
        'accuracy_meters',
        'battery_percent',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'field_technician_id');
    }
}
