<?php

namespace App\Models;

class FiscalLc116Service extends Model
{
    protected $table = 'fiscal_lc116_services';

    protected $fillable = ['code', 'description', 'pcr_applicable', 'active'];

    protected function casts(): array
    {
        return [
            'pcr_applicable' => 'boolean',
            'active' => 'boolean',
        ];
    }
}
