<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldVisitAttachment extends Model
{
    protected $fillable = [
        'field_visit_id',
        'caption',
        'mime',
        'image_data',
        'field_technician_id',
    ];

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'field_technician_id');
    }
}
