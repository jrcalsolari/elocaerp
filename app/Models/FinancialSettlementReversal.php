<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialSettlementReversal extends Model
{
    protected $fillable = [
        'financial_settlement_id',
        'reason',
        'reversed_by',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'reversed_at' => 'datetime',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(FinancialSettlement::class, 'financial_settlement_id');
    }
}
