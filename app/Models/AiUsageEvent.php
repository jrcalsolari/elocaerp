<?php

namespace App\Models;

use App\Enums\AiUsageOperation;
use App\Enums\AiUsageSource;
use Database\Factories\AiUsageEventFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Uma chamada a um provedor de IA feita pela plataforma: origem, modelo, tokens e custo exato.
 * Os textos ficam em AiUsagePayload, visível só para usuários master.
 */
class AiUsageEvent extends EloquentModel
{
    /** @use HasFactory<AiUsageEventFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'invocation_id',
        'parent_invocation_id',
        'tenant_id',
        'user_id',
        'conversation_id',
        'source',
        'operation',
        'route_name',
        'screen_key',
        'context',
        'role',
        'agent',
        'provider',
        'model',
        'requested_model',
        'input_tokens',
        'cached_input_tokens',
        'cache_write_input_tokens',
        'output_tokens',
        'reasoning_tokens',
        'total_tokens',
        'billable_units',
        'unit_type',
        'cost_usd',
        'usd_brl_rate',
        'cost_brl',
        'pricing_missing',
        'rate_fallback',
        'pricing_id',
        'steps',
        'status',
        'error_class',
        'error_message',
        'duration_ms',
        'metadata',
    ];

    public function getConnectionName(): ?string
    {
        return (string) config('ai_usage.connection', 'central');
    }

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'context' => 'array',
            'source' => AiUsageSource::class,
            'operation' => AiUsageOperation::class,
            'input_tokens' => 'integer',
            'cached_input_tokens' => 'integer',
            'cache_write_input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'total_tokens' => 'integer',
            'billable_units' => 'decimal:4',
            'cost_usd' => 'decimal:8',
            'usd_brl_rate' => 'decimal:6',
            'cost_brl' => 'decimal:6',
            'pricing_missing' => 'boolean',
            'rate_fallback' => 'boolean',
        ];
    }

    /**
     * @return HasOne<AiUsagePayload, $this>
     */
    public function payload(): HasOne
    {
        return $this->hasOne(AiUsagePayload::class, 'usage_event_id');
    }

    /**
     * @return BelongsTo<AiModelPricing, $this>
     */
    public function pricing(): BelongsTo
    {
        return $this->belongsTo(AiModelPricing::class, 'pricing_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
