<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class FieldFormTemplate extends Model
{
    protected $fillable = ['name', 'schema', 'archived_at'];

    protected function casts(): array
    {
        return [
            'schema' => 'array',
            'archived_at' => 'datetime',
        ];
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FieldFormSubmission::class);
    }
}
