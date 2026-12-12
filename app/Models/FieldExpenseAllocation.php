<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldExpenseAllocation extends Model
{
    protected $fillable = [
        'field_expense_id',
        'commercial_document_id',
        'field_visit_id',
        'amount',
        'share_percent',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'share_percent' => 'decimal:4',
        ];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(FieldExpense::class, 'field_expense_id');
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'commercial_document_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }
}
