<?php

namespace App\Models;

use App\Models\Concerns\HasStatusDefinition;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FieldExpense extends Model
{
    use HasStatusDefinition;

    protected $fillable = [
        'field_visit_id',
        'field_technician_id',
        'status',
        'amount',
        'description',
        'receipt_image',
        'expense_kind',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'field_technician_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FieldExpenseAllocation::class);
    }
}
