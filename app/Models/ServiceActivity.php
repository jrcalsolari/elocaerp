<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceActivity extends Model
{
    protected $fillable = [
        'service_code',
        'taxation_code',
        'nbs_code',
        'cnae',
        'description',
        'iss_rate',
        'iss_exigibility',
        'tp_imunidade',
        'n_processo',
        'incidence_ibge',
        'cofins_rate',
        'pis_rate',
        'csll_rate',
        'ir_rate',
        'inss_rate',
        'discount_taxes_from_total',
        'construction_civil',
        'discount_deductions_from_total',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'iss_rate' => 'decimal:4',
            'cofins_rate' => 'decimal:4',
            'pis_rate' => 'decimal:4',
            'csll_rate' => 'decimal:4',
            'ir_rate' => 'decimal:4',
            'inss_rate' => 'decimal:4',
            'discount_taxes_from_total' => 'boolean',
            'construction_civil' => 'boolean',
            'discount_deductions_from_total' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
