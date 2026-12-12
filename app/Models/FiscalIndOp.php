<?php

namespace App\Models;

class FiscalIndOp extends Model
{
    protected $connection = 'central';

    protected $table = 'fiscal_ind_op';

    protected $fillable = [
        'code',
        'description',
        'operation_pattern',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'code' => 'integer',
            'active' => 'boolean',
        ];
    }
}
