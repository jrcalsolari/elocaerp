<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Textos de entrada e saída de uma chamada de IA. Restrito a usuários master; expira pela retenção configurada.
 */
class AiUsagePayload extends EloquentModel
{
    use HasUuids;

    protected $fillable = [
        'usage_event_id',
        'instructions',
        'input_text',
        'history',
        'output_text',
        'tool_calls',
        'purged_at',
    ];

    public function getConnectionName(): ?string
    {
        return (string) config('ai_usage.connection', 'central');
    }

    protected function casts(): array
    {
        return [
            'history' => 'array',
            'tool_calls' => 'array',
            'purged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AiUsageEvent, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(AiUsageEvent::class, 'usage_event_id');
    }
}
