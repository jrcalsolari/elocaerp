<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldRecurrence extends Model
{
    protected $fillable = [
        'name',
        'field_activity_type_id',
        'partner_id',
        'rule',
        'next_run_on',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'rule' => 'array',
            'next_run_on' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function activityType(): BelongsTo
    {
        return $this->belongsTo(FieldActivityType::class, 'field_activity_type_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
