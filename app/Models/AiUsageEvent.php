<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Consumo de tokens de cada turno dos agentes de IA do ERP (copilotos de tela, GIA, automações).
 */
class AiUsageEvent extends EloquentModel
{
    use HasUuids;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'conversation_id',
        'role',
        'agent',
        'provider',
        'model',
        'input_tokens',
        'cached_input_tokens',
        'output_tokens',
        'steps',
        'status',
        'duration_ms',
        'metadata',
    ];

    public function getConnectionName(): ?string
    {
        return 'central';
    }

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }
}
