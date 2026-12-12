<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldSyncOperationReceipt extends Model
{
    protected $fillable = [
        'field_technician_id',
        'op_id',
        'kind',
        'result_id',
    ];

    public function technician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'field_technician_id');
    }
}
