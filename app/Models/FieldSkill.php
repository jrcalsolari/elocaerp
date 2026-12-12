<?php

namespace App\Models;

class FieldSkill extends Model
{
    protected $fillable = ['name', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }
}
