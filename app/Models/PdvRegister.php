<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PdvRegister extends Model
{
    protected $fillable = [
        'name',
        'code',
        'branch_id',
        'financial_account_id',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PdvCashSession::class);
    }

    public function openSession(): HasOne
    {
        return $this->hasOne(PdvCashSession::class)->where('status', 'open')->latest('opened_at');
    }
}
