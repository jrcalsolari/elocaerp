<?php

namespace App\Models;

class FiscalCredPres extends Model
{
    protected $table = 'fiscal_cred_pres';

    protected $fillable = [
        'code', 'description', 'ind_deduz_cred_pres',
        'ind_g_cbs_cred_pres', 'ind_g_ibs_cred_pres', 'active',
    ];

    protected function casts(): array
    {
        return [
            'ind_deduz_cred_pres' => 'boolean',
            'ind_g_cbs_cred_pres' => 'boolean',
            'ind_g_ibs_cred_pres' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function getConnectionName(): ?string
    {
        return 'central';
    }
}
