<?php

namespace App\Models;

use App\Enums\AgentAutonomy;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Agent extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'catalog_key',
        'catalog_module',
        'name',
        'instructions',
        'autonomy',
        'observe_delivery',
        'permission_role_id',
        'can_destructive',
        'internet_access',
        'internet_access_reason',
        'needs_connection',
        'needs_connection_reason',
        'enabled',
        'failure_count',
        'paused_by_failures',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'autonomy' => AgentAutonomy::class,
            'observe_delivery' => 'array',
            'can_destructive' => 'boolean',
            'internet_access' => 'boolean',
            'needs_connection' => 'boolean',
            'enabled' => 'boolean',
            'paused_by_failures' => 'boolean',
        ];
    }

    public function automations(): HasMany
    {
        return $this->hasMany(AgentAutomation::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AgentRun::class);
    }

    /**
     * Disponível para executar em um fluxo (o fluxo é que liga/desliga a automação).
     */
    public function isRunnable(): bool
    {
        return ! $this->paused_by_failures;
    }
}
