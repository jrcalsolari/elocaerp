<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerBankAccount extends Model
{
    protected $table = 'partner_bank_accounts';

    protected $fillable = [
        'partner_id',
        'bank_code',
        'bank_name',
        'agency',
        'account_number',
        'account_type',
        'pix_key',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
