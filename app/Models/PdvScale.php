<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PdvScale extends Model
{
    protected $fillable = [
        'name',
        'model',
        'protocol',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function channels(): HasMany
    {
        return $this->hasMany(PdvScaleChannel::class);
    }
}
