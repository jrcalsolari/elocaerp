<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FiscalDocumentTax extends Model
{
    protected $fillable = [
        'fiscal_document_item_id',
        'tax_code',
        'base_amount',
        'rate',
        'amount',
        'groups',
    ];

    protected function casts(): array
    {
        return [
            'base_amount' => 'decimal:2',
            'rate' => 'decimal:4',
            'amount' => 'decimal:2',
            'groups' => 'array',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(FiscalDocumentItem::class, 'fiscal_document_item_id');
    }
}
