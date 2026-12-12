<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldVisitRating extends Model
{
    protected $fillable = [
        'field_visit_id',
        'stars',
        'comments',
        'public_token',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'stars' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }
}
