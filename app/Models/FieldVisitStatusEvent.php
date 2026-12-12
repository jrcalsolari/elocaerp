<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldVisitStatusEvent extends Model
{
    protected $fillable = [
        'field_visit_id',
        'from_status',
        'to_status',
        'tenant_member_id',
        'field_technician_id',
        'latitude',
        'longitude',
        'distance_to_site_meters',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }
}
