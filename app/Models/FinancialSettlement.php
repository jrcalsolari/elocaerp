<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class FinancialSettlement extends Model
{
    protected $fillable = [
        'uuid',
        'financial_title_id',
        'financial_account_id',
        'payment_method_id',
        'amount',
        'settled_at',
        'notes',
        'created_by',
        'cnab_occurrence_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'settled_at' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function title(): BelongsTo
    {
        return $this->belongsTo(FinancialTitle::class, 'financial_title_id');
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(FinancialSettlementReversal::class, 'financial_settlement_id');
    }
}
