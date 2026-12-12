<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\Role;
use App\Models\TenantMember;

final class SystemRoles
{
    public const SUPER = 'super';

    public const ADMIN = 'admin';

    public const OPERATOR = 'operator';

    /**
     * Perfis de sistema com acesso total implícito (sem matriz de permissões).
     *
     * @return list<string>
     */
    public static function fullAccessRoleNames(): array
    {
        return [self::SUPER, self::ADMIN];
    }

    /**
     * Perfis padrão criados em todo tenant.
     *
     * @return list<string>
     */
    public static function defaultSystemRoleNames(): array
    {
        return [self::SUPER, self::ADMIN, self::OPERATOR];
    }

    /**
     * Perfis de acesso total não aparecem na tela Perfis (atribuição é em Usuários).
     *
     * @return list<string>
     */
    public static function hiddenFromProfileManagement(): array
    {
        return self::fullAccessRoleNames();
    }

    public static function grantsFullAccess(Role|string $role): bool
    {
        $name = $role instanceof Role ? $role->name : $role;

        return in_array($name, self::fullAccessRoleNames(), true);
    }

    public static function isImmutableSystemRole(Role $role): bool
    {
        return $role->is_system && in_array($role->name, self::fullAccessRoleNames(), true);
    }

    public static function memberHasFullAccess(?TenantMember $member): bool
    {
        if ($member === null) {
            return false;
        }

        return $member->hasAnyRole(self::fullAccessRoleNames());
    }

    /**
     * Textos de ajuda para a tela de usuários (perfil da empresa).
     *
     * @return list<array{name: string, label: string, description: string, master_only: bool}>
     */
    public static function profileGuideForUi(bool $includeSuper = false): array
    {
        $items = [
            [
                'name' => self::ADMIN,
                'label' => 'Administrador',
                'description' => 'Acesso total dentro desta empresa. Não depende da matriz de ações marcada no perfil.',
                'master_only' => false,
            ],
            [
                'name' => self::OPERATOR,
                'label' => 'Operador',
                'description' => 'Acesso conforme as permissões definidas no perfil (matriz de ações e avisos).',
                'master_only' => false,
            ],
        ];

        if ($includeSuper) {
            array_unshift($items, [
                'name' => self::SUPER,
                'label' => 'Super',
                'description' => 'Reservado a usuários master da plataforma (dono do Gestão Hub). Acesso total à empresa e à administração global; não aparece para outros usuários.',
                'master_only' => true,
            ]);
        }

        return $items;
    }
}
