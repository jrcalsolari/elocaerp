<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerLocationEnvironment extends Model
{
    protected $fillable = ['partner_location_sector_id', 'name', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(PartnerLocationSector::class, 'partner_location_sector_id');
    }
}
