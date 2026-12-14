<?php

namespace App\Models;

use App\Models\Concerns\HasStatusDefinition;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BillingCycle extends Model
{
    use HasStatusDefinition;

    protected $fillable = [
        'commercial_document_id',
        'cycle_number',
        'period_start',
        'period_end',
        'due_date',
        'amount',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'due_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'commercial_document_id');
    }

    public function financialTitle(): HasOne
    {
        // Prefere o título ativo (não cancelado) — após estorno pode haver título cancelado + novo.
        return $this->hasOne(FinancialTitle::class, 'billing_cycle_id')->ofMany(
            ['id' => 'max'],
            fn ($query) => $query->where('financial_titles.status', '!=', 'cancelled'),
        );
    }

    public function financialTitles(): HasMany
    {
        return $this->hasMany(FinancialTitle::class, 'billing_cycle_id');
    }

    public function commercialDocument(): BelongsTo
    {
        return $this->document();
    }
}
