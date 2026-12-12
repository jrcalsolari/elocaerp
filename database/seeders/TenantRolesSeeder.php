<?php

namespace Database\Seeders;

use App\Authorization\PermissionCatalog;
use App\Enums\PartnerRoleKind;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleNotificationSubscription;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Services\Authorization\DefaultModuleRolesService;
use App\Services\Organization\CompanyOnboardingService;
use App\Support\Authorization\LegacyPermissionMigrator;
use App\Support\Authorization\SystemRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\PermissionRegistrar;

class TenantRolesSeeder extends Seeder
{
    /**
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        return PermissionCatalog::allPermissionNames();
    }

    public function run(): void
    {
        Tenant::query()->pluck('id')->each(function (string $tenantId) {
            $this->seedForTenant($tenantId);
        });
    }

    public function seedForTenant(string $tenantId): void
    {
        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant) {
            return;
        }

        $tenant->run(function () use ($tenant) {
            $permissions = self::allPermissions();

            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            $this->seedRoles();
            $this->seedModuleRoles();
            LegacyPermissionMigrator::migrateTenantRoles();
            $this->assignDefaultMemberRoles($tenant);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    private function seedRoles(): void
    {
        $allNotificationEvents = array_keys(PermissionCatalog::notificationEvents());

        $super = Role::findOrCreate(SystemRoles::SUPER, 'web');
        $super->forceFill([
            'label' => 'Super',
            'is_system' => true,
        ])->save();
        $super->syncPermissions([]);
        $this->seedNotificationSubscriptions($super, $allNotificationEvents);

        $admin = Role::findOrCreate(SystemRoles::ADMIN, 'web');
        $admin->forceFill([
            'label' => 'Administrador',
            'is_system' => true,
        ])->save();
        $admin->syncPermissions([]);
        $this->seedNotificationSubscriptions($admin, $allNotificationEvents);

        $operator = Role::findOrCreate(SystemRoles::OPERATOR, 'web');
        $operator->forceFill([
            'label' => 'Operador',
            'is_system' => true,
        ])->save();

        $partnerPermissions = [];

        foreach (PartnerRoleKind::cases() as $kind) {
            $partnerPermissions[] = $kind->permission('view');
            $partnerPermissions[] = $kind->permission('create');
            $partnerPermissions[] = $kind->permission('update');
        }

        // Apenas o conjunto self-service (próprias visitas/despesas/pendências) — permissões
        // de gestão (dispatch, times, veículos, técnicos, templates de formulário, catálogo,
        // configurações) ficam de fora: Admin já as possui via full-access, e uma role custom
        // só pode conceder essas permissões a quem já as tiver (ver RoleManagementService).
        $fieldPermissions = array_values(array_intersect(self::allPermissions(), [
            'field.visits.view',
            'field.visits.update',
            'field.visits.transition',
            'field.expenses.view',
            'field.expenses.create',
            'field.expenses.update',
            'field.expenses.delete',
            'field.pendings.view',
            'field.pendings.create',
            'field.pendings.update',
            'field.pendings.delete',
            'field.catalog.view',
            'field.technicians.view',
            'field.vehicles.view',
        ]));

        $operator->syncPermissions([
            'cockpit.view',
            ...$partnerPermissions,
            ...$fieldPermissions,
            'products.view',
            'products.create',
            'products.update',
            'products.equipments.view',
            'products.equipments.create',
            'products.equipments.update',
            'commercial.quotations.view',
            'commercial.quotations.create',
            'commercial.quotations.update',
            'commercial.rentals.view',
            'commercial.rentals.create',
            'commercial.rentals.update',
            'commercial.sales.view',
            'commercial.sales.create',
            'commercial.sales.update',
            'financial.titles.view',
            'stock.view',
            'stock.adjust',
            'stock.transfer',
            'construtor.use',
            'tickets.view',
            'tickets.create',
            'tickets.update',
            'tickets.assign',
            'pdv.open',
            'pdv.sell',
        ]);
        $this->seedNotificationSubscriptions($operator, [
            'ticket.created',
            'operation.shipment.created',
            'commercial.rental.approved',
        ]);
    }

    /**
     * Perfis prontos por módulo só para empresas que já escolheram o que usam (wizard / Configurações).
     * Empresas legadas sem restrição de módulos não recebem perfis novos automaticamente.
     */
    private function seedModuleRoles(): void
    {
        $enabledModules = app(CompanyOnboardingService::class)->enabledModules();

        if ($enabledModules === null) {
            return;
        }

        app(DefaultModuleRolesService::class)->ensureForModules($enabledModules);
    }

    /**
     * @param  list<string>  $eventKeys
     */
    private function seedNotificationSubscriptions(Role $role, array $eventKeys): void
    {
        RoleNotificationSubscription::query()->where('role_id', $role->id)->delete();

        foreach ($eventKeys as $eventKey) {
            RoleNotificationSubscription::query()->create([
                'role_id' => $role->id,
                'event_key' => $eventKey,
            ]);
        }
    }

    private function assignDefaultMemberRoles(Tenant $tenant): void
    {
        $tenant->users()->each(function (User $user) {
            $member = TenantMember::query()->updateOrCreate(
                ['id' => $user->getKey()],
                [
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => true,
                    'synced_at' => Carbon::now(),
                ],
            );

            if ($user->isMaster()) {
                $member->syncRoles([SystemRoles::SUPER]);

                return;
            }

            if ($user->email === 'operador@gestaohub.test') {
                $member->syncRoles([SystemRoles::OPERATOR]);

                return;
            }

            if (! $member->roles()->exists()) {
                $member->syncRoles([SystemRoles::ADMIN]);
            }
        });
    }
}
