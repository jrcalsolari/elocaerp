<?php

namespace App\Models;

use App\Models\Concerns\NormalizesBrazilianAttributes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerAddress extends Model
{
    use NormalizesBrazilianAttributes;

    protected $fillable = [
        'partner_id',
        'type',
        'zip_code',
        'street',
        'number',
        'complement',
        'neighborhood',
        'city',
        'state',
        'ibge_code',
        'country',
        'is_primary',
        'latitude',
        'longitude',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    protected function zipCode(): Attribute
    {
        return $this->normalizedCep();
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function locationSectors(): HasMany
    {
        return $this->hasMany(PartnerLocationSector::class, 'partner_address_id');
    }
}
