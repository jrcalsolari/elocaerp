<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldFormSubmission extends Model
{
    protected $fillable = [
        'field_form_template_id',
        'field_visit_id',
        'answers',
        'context',
    ];

    protected function casts(): array
    {
        return ['answers' => 'array'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(FieldFormTemplate::class, 'field_form_template_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }
}
