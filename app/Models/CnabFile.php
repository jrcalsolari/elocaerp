<?php

namespace App\Models;

use App\Enums\CnabFileStatus;
use App\Enums\CnabFileType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CnabFile extends Model
{
    protected $fillable = [
        'type',
        'financial_account_id',
        'bank_code',
        'layout',
        'sequence',
        'original_name',
        'storage_path',
        'file_hash',
        'status',
        'items_count',
        'total_amount',
        'meta',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => CnabFileType::class,
            'status' => CnabFileStatus::class,
            'total_amount' => 'decimal:2',
            'meta' => 'array',
        ];
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CnabFileItem::class);
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(CnabOccurrence::class);
    }
}
