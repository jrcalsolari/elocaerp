<?php

namespace App\Models;

class FiscalCfop extends Model
{
    protected $fillable = ['code', 'description', 'direction', 'operation_type', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
