<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldTechnicianDevice extends Model
{
    protected $fillable = [
        'field_technician_id',
        'device_uid',
        'platform',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'field_technician_id');
    }
}
