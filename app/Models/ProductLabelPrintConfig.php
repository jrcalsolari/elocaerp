<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductLabelPrintConfig extends Model
{
    protected $fillable = [
        'name',
        'product_label_id',
        'source_type',
        'placeholder_mappings',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'placeholder_mappings' => 'array',
            'active' => 'boolean',
        ];
    }

    public function productLabel(): BelongsTo
    {
        return $this->belongsTo(ProductLabel::class);
    }
}
