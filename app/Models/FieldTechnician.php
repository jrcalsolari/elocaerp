<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FieldTechnician extends Model
{
    protected $fillable = [
        'partner_id',
        'tenant_member_id',
        'license_active',
        'device_push_token',
        'skill_ids',
        'mobile_policy',
        'archived_at',
        'base_latitude',
        'base_longitude',
        'base_location_label',
    ];

    protected function casts(): array
    {
        return [
            'license_active' => 'boolean',
            'skill_ids' => 'array',
            'mobile_policy' => 'array',
            'archived_at' => 'datetime',
            'base_latitude' => 'float',
            'base_longitude' => 'float',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function tenantMember(): BelongsTo
    {
        return $this->belongsTo(TenantMember::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(FieldVisit::class, 'responsible_technician_id');
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(FieldTeam::class, 'field_team_technician');
    }

    public function backpack(): HasOne
    {
        return $this->hasOne(Warehouse::class, 'field_technician_id')
            ->where('is_field_backpack', true);
    }
}
