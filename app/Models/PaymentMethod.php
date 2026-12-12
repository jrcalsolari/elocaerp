<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentMethod extends Model
{
    protected $fillable = [
        'name',
        'type',
        'active',
        'financial_account_id',
        'scope',
        'max_installments',
        'installment_interval_days',
        'first_installment_offset_days',
        'bank_fee',
        'operator_fee_percent',
        'late_fee_percent',
        'interest_percent',
        'auto_confirm',
        'available_pdv',
        'generates_bank_slip',
        'protest_days',
        'negativation_days',
        'write_off_days',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'available_pdv' => 'boolean',
            'generates_bank_slip' => 'boolean',
            'bank_fee' => 'decimal:2',
            'operator_fee_percent' => 'decimal:4',
            'late_fee_percent' => 'decimal:4',
            'interest_percent' => 'decimal:4',
        ];
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }
}
