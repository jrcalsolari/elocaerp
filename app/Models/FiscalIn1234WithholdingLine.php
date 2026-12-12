<?php

namespace App\Models;

class FiscalIn1234WithholdingLine extends Model
{
    protected $table = 'fiscal_in1234_withholding_lines';

    protected $fillable = [
        'revenue_code', 'description', 'ir_rate', 'csll_rate',
        'cofins_rate', 'pis_rate', 'total_rate', 'line_key', 'active',
    ];

    protected function casts(): array
    {
        return [
            'ir_rate' => 'decimal:4',
            'csll_rate' => 'decimal:4',
            'cofins_rate' => 'decimal:4',
            'pis_rate' => 'decimal:4',
            'total_rate' => 'decimal:4',
            'active' => 'boolean',
        ];
    }
}
