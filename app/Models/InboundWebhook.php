<?php

namespace App\Models;

use App\Enums\InboundPrincipalRunMode;
use App\Enums\InboundSignatureAlgorithm;
use App\Enums\InboundSignatureEncoding;
use App\Enums\InboundWebhookOperationMode;
use App\Enums\InboundWebhookStatus;
use App\Models\Concerns\HasStatusDefinition;
use App\Support\Tenancy\TenantUrl;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Configuração de um webhook de entrada: URL pública (token), validação HMAC e de/para para um destino curado.
 *
 * @property string $id
 * @property string $name
 * @property string $source_system
 * @property string $token
 * @property string $signing_secret
 * @property ?string $previous_signing_secret
 * @property string $target_key
 * @property InboundWebhookOperationMode $operation_mode
 * @property InboundSignatureAlgorithm $signature_algorithm
 * @property InboundSignatureEncoding $signature_encoding
 * @property ?array<string, mixed> $mapping
 * @property ?list<array<string, mixed>> $routes
 * @property InboundPrincipalRunMode $principal_mode
 * @property ?array<string, mixed> $sample_payload
 */
class InboundWebhook extends Model
{
    use HasStatusDefinition;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'source_system',
        'token',
        'signing_secret',
        'previous_signing_secret',
        'previous_secret_expires_at',
        'signature_header',
        'signature_algorithm',
        'signature_encoding',
        'signature_prefix',
        'timestamp_header',
        'timestamp_tolerance_seconds',
        'ip_allowlist',
        'target_key',
        'operation_mode',
        'external_id_path',
        'event_id_path',
        'filter_rules',
        'routes',
        'principal_mode',
        'mapping',
        'sample_payload',
        'listening_until',
        'trigger_flows',
        'acting_user_id',
        'status',
        'last_received_at',
        'created_by',
    ];

    protected $hidden = [
        'signing_secret',
        'previous_signing_secret',
    ];

    protected function casts(): array
    {
        return [
            'signing_secret' => 'encrypted',
            'previous_signing_secret' => 'encrypted',
            'previous_secret_expires_at' => 'datetime',
            'signature_algorithm' => InboundSignatureAlgorithm::class,
            'signature_encoding' => InboundSignatureEncoding::class,
            'operation_mode' => InboundWebhookOperationMode::class,
            'timestamp_tolerance_seconds' => 'integer',
            'ip_allowlist' => 'array',
            'filter_rules' => 'array',
            'routes' => 'array',
            'principal_mode' => InboundPrincipalRunMode::class,
            'mapping' => 'array',
            'sample_payload' => 'array',
            'listening_until' => 'datetime',
            'trigger_flows' => 'boolean',
            'last_received_at' => 'datetime',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(InboundWebhookDelivery::class);
    }

    public function actingUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acting_user_id');
    }

    public function isActive(): bool
    {
        return $this->status === InboundWebhookStatus::Active->value;
    }

    public function isListening(): bool
    {
        return $this->listening_until !== null && $this->listening_until->isFuture();
    }

    public function receiveUrl(): string
    {
        return (string) TenantUrl::absolute(route('api.inbound-webhooks.receive', ['token' => $this->token], false));
    }
}
