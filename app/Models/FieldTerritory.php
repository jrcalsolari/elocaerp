<?php

namespace App\Models;

class FieldTerritory extends Model
{
    protected $fillable = ['name', 'bounds', 'archived_at'];

    protected function casts(): array
    {
        return [
            'bounds' => 'array',
            'archived_at' => 'datetime',
        ];
    }
}
