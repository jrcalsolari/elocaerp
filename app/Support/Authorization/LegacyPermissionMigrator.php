<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Authorization\PermissionCatalog;
use App\Enums\PartnerRoleKind;
use App\Models\Permission;
use App\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Converte permissões antigas (pacotes / manage) em permissões granulares do catálogo atual.
 */
final class LegacyPermissionMigrator
{
    /**
     * @return array<string, list<string>>
     */
    public static function replacementMap(): array
    {
        $partnerViews = array_map(fn (PartnerRoleKind $k) => $k->permission('view'), PartnerRoleKind::cases());
        $partnerCreates = array_map(fn (PartnerRoleKind $k) => $k->permission('create'), PartnerRoleKind::cases());
        $partnerUpdates = array_map(fn (PartnerRoleKind $k) => $k->permission('update'), PartnerRoleKind::cases());
        $partnerDeletes = array_map(fn (PartnerRoleKind $k) => $k->permission('delete'), PartnerRoleKind::cases());

        $commercialTypes = ['quotations', 'rentals', 'sales', 'negotiations', 'proposals', 'price_tables'];

        $map = [
            'partners.view' => $partnerViews,
            'partners.create' => $partnerCreates,
            'partners.update' => $partnerUpdates,
            'partners.delete' => $partnerDeletes,
            'commercial.documents.view' => array_map(fn (string $t) => "commercial.{$t}.view", $commercialTypes),
            'commercial.documents.create' => array_map(fn (string $t) => "commercial.{$t}.create", $commercialTypes),
            'commercial.documents.update' => array_map(fn (string $t) => "commercial.{$t}.update", $commercialTypes),
            'commercial.documents.delete' => array_map(fn (string $t) => "commercial.{$t}.delete", $commercialTypes),
            'commercial.documents.cancel' => array_map(fn (string $t) => "commercial.{$t}.cancel", $commercialTypes),
            'commercial.documents.convert' => array_map(fn (string $t) => "commercial.{$t}.convert", $commercialTypes),
            'branches.manage' => ['branches.view', 'branches.create', 'branches.update', 'branches.delete'],
            'settings.users.manage' => ['settings.users.view', 'settings.users.create', 'settings.users.update', 'settings.users.delete'],
            'settings.print_layouts.manage' => ['settings.print_layouts.view', 'settings.print_layouts.create', 'settings.print_layouts.update', 'settings.print_layouts.delete'],
            'fiscal.tax_groups.manage' => ['fiscal.tax_groups.view', 'fiscal.tax_groups.create', 'fiscal.tax_groups.update', 'fiscal.tax_groups.delete'],
            'fiscal.operation_natures.manage' => ['fiscal.operation_natures.view', 'fiscal.operation_natures.create', 'fiscal.operation_natures.update', 'fiscal.operation_natures.delete'],
            'fiscal.ncms.manage' => ['fiscal.ncms.view', 'fiscal.ncms.create', 'fiscal.ncms.update', 'fiscal.ncms.delete'],
            'fiscal.service_activities.manage' => ['fiscal.service_activities.view', 'fiscal.service_activities.create', 'fiscal.service_activities.update', 'fiscal.service_activities.delete'],
            'tickets.sla_policies.manage' => ['settings.sla_policies.view', 'settings.sla_policies.create', 'settings.sla_policies.update', 'settings.sla_policies.delete'],
            'webhooks.manage' => ['platform.webhooks.view', 'platform.webhooks.create', 'platform.webhooks.update', 'platform.webhooks.delete'],
            'import_export.manage' => ['platform.import_export.view', 'platform.import_export.create', 'platform.import_export.update', 'platform.import_export.delete'],
        ];

        return $map;
    }

    /**
     * @param  list<string>  $permissionNames
     * @return list<string>
     */
    public static function expand(array $permissionNames): array
    {
        $map = self::replacementMap();
        $expanded = $permissionNames;

        foreach ($permissionNames as $name) {
            if (isset($map[$name])) {
                $expanded = array_merge($expanded, $map[$name]);
            }
        }

        $valid = PermissionCatalog::allPermissionNames();

        return array_values(array_unique(array_intersect($expanded, $valid)));
    }

    public static function migrateTenantRoles(): void
    {
        $valid = PermissionCatalog::allPermissionNames();

        Role::query()->each(function (Role $role) {
            $names = $role->permissions->pluck('name')->all();
            $expanded = self::expand($names);
            $role->syncPermissions($expanded);
        });

        $obsolete = array_keys(self::replacementMap());

        Permission::query()
            ->whereIn('name', $obsolete)
            ->each(fn (Permission $permission) => $permission->delete());

        Permission::query()
            ->whereNotIn('name', $valid)
            ->each(fn (Permission $permission) => $permission->delete());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
