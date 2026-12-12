<?php

namespace App\Models\Concerns;

use App\Models\TenantMember;
use App\Support\Authorization\PermissionChecker;
use App\Support\Authorization\TenantMemberAuthorizer;
use Illuminate\Support\Collection;
use Spatie\Permission\Contracts\Role;

trait AuthorizesViaTenantMember
{
    public function tenantMember(): ?TenantMember
    {
        return TenantMemberAuthorizer::member($this);
    }

    /**
     * @param  string|array<int, string>|Role|Collection  $roles
     */
    public function hasRole($roles, ?string $guard = null): bool
    {
        $member = $this->tenantMember();

        return $member ? $member->hasRole($roles, $guard) : false;
    }

    /**
     * @param  string|array<int, string>|Role|Collection  $roles
     */
    public function assignRole(...$roles): static
    {
        TenantMemberAuthorizer::ensureMember($this)->assignRole(...$roles);

        return $this;
    }

    /**
     * @param  string|array<int, string>|Role|Collection  $roles
     */
    public function syncRoles($roles): static
    {
        TenantMemberAuthorizer::syncRoles($this, is_array($roles) ? $roles : [$roles]);

        return $this;
    }

    public function getRoleNames(): Collection
    {
        $member = $this->tenantMember();

        return $member ? $member->getRoleNames() : collect();
    }

    public function getAllPermissions(): Collection
    {
        return TenantMemberAuthorizer::permissions($this);
    }

    public function can($ability, $arguments = []): bool
    {
        if ($this->isMaster()) {
            return true;
        }

        if (tenancy()->initialized && is_string($ability) && ! str_contains($ability, '\\')) {
            return PermissionChecker::userCan($this, $ability);
        }

        return parent::can($ability, $arguments);
    }
}
