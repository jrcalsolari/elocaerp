<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationFieldMap extends Model
{
    protected $fillable = [
        'automation_connection_action_id',
        'source_field',
        'target_field',
        'mode',
        'fixed_value',
        'sort_order',
    ];

    public function action(): BelongsTo
    {
        return $this->belongsTo(AutomationConnectionAction::class, 'automation_connection_action_id');
    }
}
