<?php

namespace App\Models;

use App\Enums\TenantPersonType;
use App\Enums\TenantProvisionStatus;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase;
    use HasDomains;

    protected $casts = [
        'address' => 'array',
        'security_mfa_methods' => 'array',
        'person_type' => TenantPersonType::class,
        'provision_status' => TenantProvisionStatus::class,
        'provision_progress' => 'integer',
        'field_license_snapshot_at' => 'datetime',
    ];

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'trade_name',
            'person_type',
            'document',
            'document_digits',
            'phone',
            'email',
            'address',
            'provision_status',
            'provision_progress',
            'provision_step',
            'provision_error',
            'security_mfa_methods',
            'field_max_technician_licenses',
            'field_license_active_snapshot',
            'field_license_snapshot_at',
        ];
    }

    public function isProvisionReady(): bool
    {
        return $this->provision_status === TenantProvisionStatus::Ready;
    }

    public function isProvisioning(): bool
    {
        return $this->provision_status?->isBusy() ?? false;
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_user')
            ->withTimestamps();
    }

    public function primaryDomain(): ?string
    {
        return $this->domains()->value('domain');
    }
}
