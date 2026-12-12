<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancialAccount extends Model
{
    protected $fillable = [
        'name',
        'type',
        'bank_code',
        'agency',
        'agency_digit',
        'account_number',
        'account_digit',
        'wallet',
        'wallet_variation',
        'convenio',
        'beneficiary_code',
        'client_code',
        'transmission_code',
        'posto',
        'ios',
        'cnab_layout',
        'next_our_number',
        'next_remittance_number',
        'default_instructions',
        'cnab_enabled',
        'balance',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'active' => 'boolean',
            'cnab_enabled' => 'boolean',
            'default_instructions' => 'array',
            'next_our_number' => 'integer',
            'next_remittance_number' => 'integer',
        ];
    }

    public function bankSlips(): HasMany
    {
        return $this->hasMany(BankSlip::class);
    }
}
