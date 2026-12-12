<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentRun extends Model
{
    protected $fillable = [
        'agent_id',
        'agent_automation_id',
        'trigger_kind',
        'subject_type',
        'subject_id',
        'idempotency_key',
        'status',
        'summary',
        'steps_log',
        'used_internet',
        'error_message',
        'started_at',
        'finished_at',
        'parent_run_id',
        'root_run_id',
        'invoke_depth',
        'invoked_by_node_id',
        'context',
        'skip_reason',
        'evaluation_meta',
    ];

    protected function casts(): array
    {
        return [
            'steps_log' => 'array',
            'context' => 'array',
            'evaluation_meta' => 'array',
            'used_internet' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function automation(): BelongsTo
    {
        return $this->belongsTo(AgentAutomation::class, 'agent_automation_id');
    }
}
