<?php

namespace App\Models;

use App\Models\Concerns\NormalizesBrazilianAttributes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerContact extends Model
{
    use NormalizesBrazilianAttributes;

    protected $fillable = [
        'partner_id',
        'name',
        'role',
        'email',
        'phone',
        'whatsapp',
        'whatsapp_country_code',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    protected function phone(): Attribute
    {
        return $this->normalizedPhone();
    }

    protected function whatsapp(): Attribute
    {
        return $this->normalizedPhone();
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
