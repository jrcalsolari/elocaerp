<?php

namespace App\Models;

use App\Enums\InboundWebhookDeliveryStatus;
use App\Models\Concerns\HasStatusDefinition;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evento recebido por um webhook de entrada, com payload, resultado e erros do processamento.
 *
 * @property string $id
 * @property string $inbound_webhook_id
 * @property InboundWebhookDeliveryStatus $status
 * @property ?array<string, mixed> $payload
 * @property ?array<string, mixed> $result
 * @property ?array<string, mixed> $errors
 */
class InboundWebhookDelivery extends Model
{
    use HasStatusDefinition;

    protected $fillable = [
        'inbound_webhook_id',
        'idempotency_key',
        'is_test',
        'replay_of_id',
        'source_ip',
        'headers',
        'payload',
        'payload_bytes',
        'signature_valid',
        'external_id',
        'actions_run',
        'status',
        'attempts',
        'result',
        'errors',
        'error_message',
        'duration_ms',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'is_test' => 'boolean',
            'headers' => 'array',
            'payload' => 'array',
            'payload_bytes' => 'integer',
            'signature_valid' => 'boolean',
            'status' => InboundWebhookDeliveryStatus::class,
            'attempts' => 'integer',
            'result' => 'array',
            'actions_run' => 'array',
            'errors' => 'array',
            'duration_ms' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(InboundWebhook::class, 'inbound_webhook_id')->withTrashed();
    }

    public function replayOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replay_of_id');
    }
}
