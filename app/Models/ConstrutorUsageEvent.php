<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as EloquentModel;

class ConstrutorUsageEvent extends EloquentModel
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'tenant_id',
        'user_id',
        'page_id',
        'provider',
        'model',
        'input_tokens',
        'output_tokens',
        'estimated_cost',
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
            'estimated_cost' => 'decimal:6',
            'metadata' => 'array',
        ];
    }
}
