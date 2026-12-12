<?php

namespace App\Construtor\Validation;

use App\Models\User;

class PermissionValidator
{
    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>|null  $pagePermissions
     * @return list<string>
     */
    public function validate(User $user, array $schema, ?array $pagePermissions = null): array
    {
        $errors = [];

        if ($pagePermissions !== null) {
            foreach ($pagePermissions as $permission) {
                if (! $user->can($permission)) {
                    $errors[] = 'Você não possui permissão para acessar esta tela.';
                    break;
                }
            }
        }

        return $errors;
    }
}
