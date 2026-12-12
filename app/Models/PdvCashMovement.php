<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PdvCashMovement extends Model
{
    protected $fillable = [
        'pdv_cash_session_id',
        'type',
        'amount',
        'post_to_financial',
        'partner_id',
        'payment_method_id',
        'commercial_document_id',
        'financial_title_id',
        'financial_settlement_id',
        'cash_flow_entry_id',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'post_to_financial' => 'boolean',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PdvCashSession::class, 'pdv_cash_session_id');
    }

    public function commercialDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class);
    }

    public function financialTitle(): BelongsTo
    {
        return $this->belongsTo(FinancialTitle::class);
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(FinancialSettlement::class, 'financial_settlement_id');
    }

    public function cashFlowEntry(): BelongsTo
    {
        return $this->belongsTo(CashFlowEntry::class);
    }
}
