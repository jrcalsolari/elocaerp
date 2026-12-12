<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AutomationConnectionAction extends Model
{
    protected $fillable = [
        'automation_connection_id',
        'name',
        'http_method',
        'path',
        'enabled',
        'purpose',
        'response_hints',
        'retry_policy',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'response_hints' => 'array',
            'retry_policy' => 'array',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(AutomationConnection::class, 'automation_connection_id');
    }

    public function fieldMaps(): HasMany
    {
        return $this->hasMany(AutomationFieldMap::class)->orderBy('sort_order');
    }
}
