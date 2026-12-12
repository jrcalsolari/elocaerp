<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FiscalDocumentItem extends Model
{
    protected $fillable = [
        'fiscal_document_id',
        'product_id',
        'description',
        'quantity',
        'unit_price',
        'total',
        'cfop',
        'ncm',
        'cst_icms',
        'cst_ibs',
        'class_trib',
        'c_trib_nac',
        'u_trib',
        'q_trib',
        'bens_moveis',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'total' => 'decimal:2',
            'q_trib' => 'decimal:4',
            'bens_moveis' => 'array',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(FiscalDocument::class, 'fiscal_document_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function taxes(): HasMany
    {
        return $this->hasMany(FiscalDocumentTax::class);
    }
}
