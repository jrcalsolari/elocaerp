<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CnabFileItem extends Model
{
    protected $fillable = [
        'cnab_file_id',
        'bank_slip_id',
        'financial_title_id',
        'our_number',
        'movement',
        'occurrence_code',
    ];

    public function cnabFile(): BelongsTo
    {
        return $this->belongsTo(CnabFile::class);
    }

    public function bankSlip(): BelongsTo
    {
        return $this->belongsTo(BankSlip::class);
    }

    public function financialTitle(): BelongsTo
    {
        return $this->belongsTo(FinancialTitle::class);
    }
}
