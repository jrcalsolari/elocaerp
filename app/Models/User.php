<?php

namespace App\Models;

use App\Models\Concerns\AuthorizesViaTenantMember;
use App\Models\Concerns\HasSanctumPersonalTokens;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'must_change_password', 'mfa_method'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use AuthorizesViaTenantMember, HasApiTokens, HasFactory, HasSanctumPersonalTokens, HasUuids, Notifiable, TwoFactorAuthenticatable;

    /**
     * Usuários são centrais (não por tenant).
     */
    public function getConnectionName(): ?string
    {
        return 'central';
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_user')
            ->withTimestamps();
    }

    public function isMaster(): bool
    {
        return (bool) $this->is_master;
    }

    /**
     * Permissões Spatie ficam no guard web; API/Sanctum reutiliza o mesmo RBAC.
     */
    public function getDefaultGuardName(): string
    {
        return 'web';
    }

    public function canAccessTenant(Tenant|string|null $tenant): bool
    {
        if ($this->isMaster()) {
            return true;
        }

        if ($tenant === null) {
            return false;
        }

        $tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;

        return $this->tenants()->where('tenants.id', $tenantId)->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_master' => 'boolean',
            'must_change_password' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function usesEmailMfa(): bool
    {
        return $this->mfa_method === 'email';
    }

    public function usesTotpMfa(): bool
    {
        return $this->mfa_method === 'totp'
            && $this->two_factor_secret !== null
            && $this->two_factor_confirmed_at !== null;
    }
}
