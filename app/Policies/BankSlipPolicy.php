<?php

namespace App\Policies;

use App\Models\BankSlip;
use App\Models\CnabFile;
use App\Models\User;

class BankSlipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('financial.boletos.view');
    }

    public function remit(User $user): bool
    {
        return $user->can('financial.boletos.remit');
    }

    public function processReturn(User $user): bool
    {
        return $user->can('financial.boletos.return');
    }

    public function print(User $user, BankSlip $bankSlip): bool
    {
        return $user->can('financial.boletos.view');
    }

    public function download(User $user, CnabFile $cnabFile): bool
    {
        return $user->can('financial.boletos.view');
    }
}
