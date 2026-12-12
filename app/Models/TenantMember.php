<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Traits\HasRoles;

class TenantMember extends Model
{
    use HasRoles;
    use HasUuids;

    protected string $guard_name = 'web';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'email',
        'is_active',
        'location_access',
        'intro_tour_index',
        'intro_tour_completed_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
            'intro_tour_index' => 'integer',
            'intro_tour_completed_at' => 'datetime',
        ];
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }

    public function notificationMutes(): HasMany
    {
        return $this->hasMany(UserNotificationMute::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'tenant_member_branches', 'tenant_member_id', 'branch_id');
    }

    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'tenant_member_warehouses', 'tenant_member_id', 'warehouse_id');
    }
}
