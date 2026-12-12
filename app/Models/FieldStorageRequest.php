<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldStorageRequest extends Model
{
    protected $fillable = [
        'field_technician_id',
        'field_visit_id',
        'product_id',
        'quantity',
        'status',
        'notes',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'delivered_at' => 'datetime',
        ];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'field_technician_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
