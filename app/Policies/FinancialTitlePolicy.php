<?php

namespace App\Policies;

use App\Models\FinancialTitle;
use App\Models\User;
use App\Support\Authorization\FinancialTitlePermissions;

/**
 * Acesso a títulos respeita a direção: perfil só de contas a pagar não vê nem altera contas a receber (e vice-versa).
 */
class FinancialTitlePolicy
{
    public function viewAny(User $user): bool
    {
        return FinancialTitlePermissions::allows($user, 'view');
    }

    public function view(User $user, FinancialTitle $financialTitle): bool
    {
        return FinancialTitlePermissions::allows($user, 'view', $financialTitle->type);
    }

    public function create(User $user): bool
    {
        return FinancialTitlePermissions::allows($user, 'create');
    }

    public function update(User $user, FinancialTitle $financialTitle): bool
    {
        return FinancialTitlePermissions::allows($user, 'update', $financialTitle->type);
    }

    public function delete(User $user, FinancialTitle $financialTitle): bool
    {
        return FinancialTitlePermissions::allows($user, 'delete', $financialTitle->type);
    }

    public function settle(User $user, FinancialTitle $financialTitle): bool
    {
        return FinancialTitlePermissions::allows($user, 'view', $financialTitle->type);
    }
}
