<?php

namespace App\Models;

use App\Enums\BankSlipStatus;
use App\Models\Concerns\HasStatusDefinition;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class BankSlip extends Model
{
    use HasStatusDefinition;

    protected $fillable = [
        'uuid',
        'financial_title_id',
        'financial_account_id',
        'payment_method_id',
        'our_number',
        'document_number',
        'digitable_line',
        'barcode',
        'status',
        'instructions_snapshot',
        'is_current',
    ];

    protected function casts(): array
    {
        return [
            'status' => BankSlipStatus::class,
            'instructions_snapshot' => 'array',
            'is_current' => 'boolean',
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

    public function financialTitle(): BelongsTo
    {
        return $this->belongsTo(FinancialTitle::class);
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(CnabOccurrence::class);
    }

    public function requiresBankWriteOff(): bool
    {
        return in_array($this->status, [
            BankSlipStatus::Remitted,
            BankSlipStatus::Registered,
            BankSlipStatus::WriteOffPending,
        ], true);
    }
}
