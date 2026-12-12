<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldVehicleCheckout extends Model
{
    protected $fillable = [
        'asset_id',
        'field_technician_id',
        'type',
        'odometer_km',
        'metadata',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'field_technician_id');
    }
}
