<?php

namespace App\Models;

use App\Enums\CnabOccurrenceEvent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CnabOccurrence extends Model
{
    protected $fillable = [
        'financial_title_id',
        'bank_slip_id',
        'cnab_file_id',
        'direction',
        'event',
        'bank_code',
        'reasons',
        'paid_amount',
        'interest_amount',
        'fine_amount',
        'discount_amount',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'event' => CnabOccurrenceEvent::class,
            'reasons' => 'array',
            'paid_amount' => 'decimal:2',
            'interest_amount' => 'decimal:2',
            'fine_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'processed_at' => 'datetime',
        ];
    }

    public function financialTitle(): BelongsTo
    {
        return $this->belongsTo(FinancialTitle::class);
    }

    public function bankSlip(): BelongsTo
    {
        return $this->belongsTo(BankSlip::class);
    }

    public function cnabFile(): BelongsTo
    {
        return $this->belongsTo(CnabFile::class);
    }
}
