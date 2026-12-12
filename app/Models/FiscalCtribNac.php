<?php

namespace App\Models;

class FiscalCtribNac extends Model
{
    protected $table = 'fiscal_ctrib_nac';

    protected $fillable = ['code', 'description', 'group_xml', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
