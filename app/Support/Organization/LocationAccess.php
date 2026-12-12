<?php

namespace App\Support\Organization;

use App\Models\Branch;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Authorization\SystemRoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class LocationAccess
{
    /** Liga o recorte de filiais fora de requisições web (fila/console) enquanto roda trabalho em nome de um usuário. */
    private static bool $forceScopes = false;

    private bool $fullAccess = true;

    /** @var list<string>|null null = todas */
    private ?array $branchIds = null;

    /** @var list<string>|null null = todos (dentro das filiais permitidas) */
    private ?array $warehouseIds = null;

    public static function resolveForAuthenticatedUser(): self
    {
        $user = Auth::user();

        if ($user === null) {
            return new self;
        }

        return self::resolveForUser($user);
    }

    public static function resolveForUser(User $user): self
    {
        $instance = new self;

        if (! tenancy()->initialized) {
            return $instance;
        }

        if ($user->isMaster()) {
            return $instance;
        }

        $member = TenantMember::query()->find($user->getKey());

        if ($member === null || $member->location_access === 'all') {
            return $instance;
        }

        $instance->fullAccess = false;
        $instance->branchIds = $member->branches()->pluck('branches.id')->map(fn ($id) => (string) $id)->all();
        $instance->warehouseIds = $member->warehouses()->pluck('warehouses.id')->map(fn ($id) => (string) $id)->all();

        return $instance;
    }

    public function hasFullAccess(): bool
    {
        return $this->fullAccess;
    }

    /**
     * @return list<string>|null
     */
    public function branchIds(): ?array
    {
        return $this->branchIds;
    }

    /**
     * @return list<string>|null
     */
    public function warehouseIds(): ?array
    {
        return $this->warehouseIds;
    }

    public function canAccessBranch(?string $branchId): bool
    {
        if ($branchId === null || $branchId === '') {
            return true;
        }

        if ($this->fullAccess) {
            return true;
        }

        return in_array($branchId, $this->branchIds ?? [], true);
    }

    public function canAccessWarehouse(?string $warehouseId): bool
    {
        if ($warehouseId === null || $warehouseId === '') {
            return true;
        }

        if ($this->fullAccess) {
            return true;
        }

        return in_array($warehouseId, $this->warehouseIds ?? [], true);
    }

    public function assertCanAccessBranch(?string $branchId): void
    {
        if (! $this->canAccessBranch($branchId)) {
            abort(403, 'Você não tem acesso a esta filial.');
        }
    }

    public function assertCanAccessWarehouse(?string $warehouseId): void
    {
        if (! $this->canAccessWarehouse($warehouseId)) {
            abort(403, 'Você não tem acesso a este depósito.');
        }
    }

    /**
     * @param  Builder<Branch>  $query
     */
    public function constrainBranches(Builder $query): void
    {
        if ($this->fullAccess) {
            return;
        }

        $ids = $this->branchIds ?? [];

        if ($ids === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn($query->getModel()->getQualifiedKeyName(), $ids);
    }

    /**
     * @param  Builder<Warehouse>  $query
     */
    public function constrainWarehouses(Builder $query): void
    {
        if ($this->fullAccess) {
            return;
        }

        $ids = $this->warehouseIds ?? [];

        if ($ids === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn($query->getModel()->getQualifiedKeyName(), $ids);
    }

    /**
     * @param  Builder<Model>  $query
     */
    public function constrainBranchColumn(Builder $query, string $column = 'branch_id'): void
    {
        if ($this->fullAccess) {
            return;
        }

        $ids = $this->branchIds ?? [];

        if ($ids === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn($column, $ids);
    }

    /**
     * @param  Builder<Model>  $query
     */
    public function constrainWarehouseColumn(Builder $query, string $column = 'warehouse_id'): void
    {
        if ($this->fullAccess) {
            return;
        }

        $ids = $this->warehouseIds ?? [];

        if ($ids === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn($column, $ids);
    }

    public static function shouldApplyScopes(): bool
    {
        return (self::$forceScopes || ! app()->runningInConsole()) && tenancy()->initialized;
    }

    /**
     * Executa o callback com as filiais e depósitos do usuário valendo também na fila/console
     * (ex.: agente da Central rodando em nome de quem o delegou). Restaura o estado anterior ao terminar.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public static function runScopedAs(User $user, callable $callback): mixed
    {
        $previousForce = self::$forceScopes;
        $previousInstance = app()->bound(self::class) ? app(self::class) : null;

        self::$forceScopes = true;
        app()->instance(self::class, self::resolveForUser($user));

        try {
            return $callback();
        } finally {
            self::$forceScopes = $previousForce;

            if ($previousInstance !== null) {
                app()->instance(self::class, $previousInstance);
            } else {
                app()->forgetInstance(self::class);
            }
        }
    }

    public static function defaultLocationAccessForRole(string $roleName): string
    {
        if (in_array($roleName, [SystemRoles::SUPER, SystemRoles::ADMIN], true)) {
            return 'all';
        }

        return 'restricted';
    }

    public static function userHasFullLocationAccess(User $user): bool
    {
        if ($user->isMaster()) {
            return true;
        }

        if (! tenancy()->initialized) {
            return true;
        }

        $member = TenantMember::query()->find($user->getKey());

        return $member === null || $member->location_access === 'all';
    }
}
