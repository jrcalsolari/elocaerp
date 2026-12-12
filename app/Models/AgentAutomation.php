<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgentAutomation extends Model
{
    protected $fillable = [
        'agent_id',
        'name',
        'enabled',
        'flow_graph',
        'trigger_config',
        'filter_config',
        'last_triggered_at',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'flow_graph' => 'array',
            'trigger_config' => 'array',
            'filter_config' => 'array',
            'last_triggered_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AgentRun::class);
    }
}
