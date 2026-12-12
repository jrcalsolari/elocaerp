<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    use HasUuids;

    protected $fillable = [
        'name',
        'guard_name',
        'team_id',
        'label',
        'is_system',
    ];

    public function getConnectionName(): ?string
    {
        return tenancy()->initialized ? null : 'central';
    }

    public function notificationSubscriptions(): HasMany
    {
        return $this->hasMany(RoleNotificationSubscription::class);
    }

    public function displayLabel(): string
    {
        return $this->label ?: $this->name;
    }
}
