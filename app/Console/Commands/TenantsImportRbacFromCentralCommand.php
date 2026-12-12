<?php

namespace App\Console\Commands;

use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleNotificationSubscription;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class TenantsImportRbacFromCentralCommand extends Command
{
    protected $signature = 'tenants:import-rbac-from-central {tenant? : ID do tenant (omitir para todos)}';

    protected $description = 'Copia perfis, permissões e vínculos Spatie do central (team_id) para o banco tenant';

    public function handle(): int
    {
        $teamKey = config('permission.column_names.team_foreign_key', 'team_id');

        $query = Tenant::query();

        if ($this->argument('tenant')) {
            $query->whereKey($this->argument('tenant'));
        }

        $tenants = $query->get();

        if ($tenants->isEmpty()) {
            $this->warn('Nenhum tenant encontrado.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            $this->importTenant((string) $tenant->getKey(), $teamKey);
        }

        return self::SUCCESS;
    }

    private function importTenant(string $tenantId, string $teamKey): void
    {
        $this->info("Importando RBAC para tenant {$tenantId}…");

        $centralRoles = DB::connection('central')
            ->table('roles')
            ->where($teamKey, $tenantId)
            ->get();

        if ($centralRoles->isEmpty()) {
            $this->line('  Nenhum perfil central com team_id; pulando cópia de papéis.');

            return;
        }

        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant) {
            return;
        }

        $roleMap = [];

        $tenant->run(function () use ($centralRoles, $tenantId, &$roleMap) {
            $permissionNames = DB::connection('central')
                ->table('permissions')
                ->pluck('name')
                ->all();

            foreach ($permissionNames as $name) {
                Permission::findOrCreate($name);
            }

            foreach ($centralRoles as $centralRole) {
                $role = Role::query()->updateOrCreate(
                    ['name' => $centralRole->name, 'guard_name' => $centralRole->guard_name],
                    [
                        'label' => $centralRole->label ?? null,
                        'is_system' => (bool) ($centralRole->is_system ?? false),
                    ],
                );

                $roleMap[$centralRole->id] = $role->id;

                $permissionIds = DB::connection('central')
                    ->table('role_has_permissions')
                    ->where('role_id', $centralRole->id)
                    ->pluck('permission_id');

                $names = DB::connection('central')
                    ->table('permissions')
                    ->whereIn('id', $permissionIds)
                    ->pluck('name')
                    ->all();

                $role->syncPermissions($names);

                $events = DB::connection('central')
                    ->table('role_notification_subscriptions')
                    ->where('role_id', $centralRole->id)
                    ->pluck('event_key');

                RoleNotificationSubscription::query()->where('role_id', $role->id)->delete();

                foreach ($events as $eventKey) {
                    RoleNotificationSubscription::query()->create([
                        'role_id' => $role->id,
                        'event_key' => $eventKey,
                    ]);
                }
            }

            $pivotRows = DB::connection('central')
                ->table('model_has_roles')
                ->where($teamKey, $tenantId)
                ->where('model_type', User::class)
                ->get();

            foreach ($pivotRows as $row) {
                $member = TenantMember::query()->find($row->model_id);

                if (! $member) {
                    continue;
                }

                $centralRoleId = $row->role_id;
                $tenantRoleId = $roleMap[$centralRoleId] ?? null;

                if ($tenantRoleId === null) {
                    continue;
                }

                $role = Role::query()->find($tenantRoleId);

                if ($role) {
                    $member->assignRole($role);
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        $this->line('  Concluído.');
    }
}
