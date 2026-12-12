<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerLocationSector extends Model
{
    protected $fillable = ['partner_address_id', 'name', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(PartnerAddress::class, 'partner_address_id');
    }

    public function environments(): HasMany
    {
        return $this->hasMany(PartnerLocationEnvironment::class, 'partner_location_sector_id');
    }
}
