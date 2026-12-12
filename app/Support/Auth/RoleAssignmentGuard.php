<?php

namespace App\Support\Auth;

use App\Models\Role;
use App\Models\User;
use App\Support\Authorization\PermissionChecker;
use App\Support\Authorization\SystemRoles;

final class RoleAssignmentGuard
{
    private const PRIVILEGED_ROLES = [
        SystemRoles::SUPER,
        SystemRoles::ADMIN,
    ];

    public static function assertCanAssign(User $actor, ?string $roleName, ?User $target = null): void
    {
        if ($roleName === null || $roleName === '') {
            return;
        }

        if ($roleName === SystemRoles::SUPER && ($target === null || ! $target->isMaster())) {
            abort(403, 'O perfil Super só pode ser usado por usuários master da plataforma.');
        }

        if ($actor->isMaster()) {
            return;
        }

        if (in_array($roleName, self::PRIVILEGED_ROLES, true)) {
            abort(403, 'Somente usuários master podem atribuir os perfis Super ou Administrador.');
        }

        // Defesa em profundidade: mesmo uma role custom (não super/admin) não pode
        // carregar permissão que o próprio ator atribuindo não possui — fecha o caminho
        // de auto-escalonamento via role pré-existente com permissões além do ator.
        $role = Role::query()->where('name', $roleName)->first();

        if ($role === null) {
            return;
        }

        $rolePermissions = $role->permissions->pluck('name')->all();
        $actorPermissions = PermissionChecker::permissionsForUser($actor);

        if (array_diff($rolePermissions, $actorPermissions) !== []) {
            abort(403, 'Você não pode atribuir um perfil com permissões que você mesmo não possui.');
        }
    }
}
