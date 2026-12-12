<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;

class FieldPublicLink extends Model
{
    protected $fillable = [
        'token',
        'purpose',
        'linkable_type',
        'linkable_id',
        'expires_at',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function linkable(): MorphTo
    {
        return $this->morphTo();
    }
}
