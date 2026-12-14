<?php

namespace App\Models;

class ProductUnit extends Model
{
    protected $fillable = ['code', 'name', 'fractional_quantity', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'fractional_quantity' => 'boolean'];
    }
}
