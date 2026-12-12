<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchAttendanceWindow extends Model
{
    protected $fillable = [
        'branch_id',
        'weekday',
        'start_time',
        'end_time',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
