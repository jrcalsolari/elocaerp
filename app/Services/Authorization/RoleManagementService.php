<?php

namespace App\Services\Authorization;

use App\Authorization\PermissionCatalog;
use App\Models\Role;
use App\Models\RoleNotificationSubscription;
use App\Models\TenantMember;
use App\Models\User;
use App\Support\Authorization\PermissionChecker;
use App\Support\Authorization\SystemRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class RoleManagementService
{
    /**
     * @param  array{name: string, label: string, permissions?: list<string>, notification_events?: list<string>}  $data
     */
    public function create(array $data, User $actor): Role
    {
        return DB::transaction(function () use ($data, $actor) {
            $name = Str::slug($data['name'], '_');

            if (Role::query()->where('name', $name)->exists()) {
                throw ValidationException::withMessages(['name' => 'Já existe um perfil com este identificador.']);
            }

            $role = Role::query()->create([
                'name' => $name,
                'label' => $data['label'],
                'guard_name' => 'web',
                'is_system' => false,
            ]);

            $this->syncPermissions($role, $data['permissions'] ?? [], $actor);
            $this->syncNotificationEvents($role, $data['notification_events'] ?? []);

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role->fresh(['permissions', 'notificationSubscriptions']);
        });
    }

    /**
     * @param  array{label?: string, permissions?: list<string>, notification_events?: list<string>}  $data
     */
    public function update(Role $role, array $data, User $actor): Role
    {
        if (SystemRoles::isImmutableSystemRole($role)) {
            throw ValidationException::withMessages(['role' => 'Este perfil de sistema não pode ser alterado.']);
        }

        return DB::transaction(function () use ($role, $data, $actor) {
            if (isset($data['label'])) {
                $role->label = $data['label'];
                $role->save();
            }

            if (array_key_exists('permissions', $data)) {
                $this->syncPermissions($role, $data['permissions'] ?? [], $actor);
            }

            if (array_key_exists('notification_events', $data)) {
                $this->syncNotificationEvents($role, $data['notification_events'] ?? []);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return $role->fresh(['permissions', 'notificationSubscriptions']);
        });
    }

    public function delete(Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages(['role' => 'Perfis de sistema não podem ser excluídos.']);
        }

        $assigned = TenantMember::query()
            ->whereHas('roles', fn ($query) => $query->whereKey($role->id))
            ->exists();

        if ($assigned) {
            throw ValidationException::withMessages(['role' => 'Existem usuários vinculados a este perfil.']);
        }

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function syncPermissions(Role $role, array $permissions, User $actor): void
    {
        $valid = array_intersect(PermissionCatalog::allPermissionNames(), PermissionChecker::permissionsForUser($actor));
        $filtered = array_values(array_intersect($permissions, $valid));

        $role->syncPermissions($filtered);
    }

    /**
     * @param  list<string>  $eventKeys
     */
    private function syncNotificationEvents(Role $role, array $eventKeys): void
    {
        $valid = array_keys(PermissionCatalog::notificationEvents());
        $filtered = array_values(array_intersect($eventKeys, $valid));

        RoleNotificationSubscription::query()->where('role_id', $role->id)->delete();

        foreach ($filtered as $eventKey) {
            RoleNotificationSubscription::query()->create([
                'role_id' => $role->id,
                'event_key' => $eventKey,
            ]);
        }
    }
}
