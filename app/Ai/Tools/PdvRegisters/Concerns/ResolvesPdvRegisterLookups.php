<?php

namespace App\Ai\Tools\PdvRegisters\Concerns;

use App\Models\Branch;
use App\Models\FinancialAccount;
use Laravel\Ai\Tools\Request;

trait ResolvesPdvRegisterLookups
{
    protected function resolveBranchId(Request $request): ?string
    {
        $branchId = (string) $request->string('branch_id');

        if ($branchId !== '' && Branch::query()->whereKey($branchId)->exists()) {
            return $branchId;
        }

        $branchName = trim((string) $request->string('branch_name'));

        if ($branchName === '') {
            return null;
        }

        return Branch::query()
            ->where('name', 'like', $branchName)
            ->orWhere('name', 'like', "%{$branchName}%")
            ->value('id');
    }

    protected function resolveFinancialAccountId(Request $request): ?string
    {
        $accountId = (string) $request->string('financial_account_id');

        if ($accountId !== '' && FinancialAccount::query()->whereKey($accountId)->exists()) {
            return $accountId;
        }

        $accountName = trim((string) $request->string('financial_account_name'));

        if ($accountName === '') {
            return null;
        }

        return FinancialAccount::query()
            ->where('type', 'cash')
            ->where(function ($query) use ($accountName) {
                $query->where('name', 'like', $accountName)
                    ->orWhere('name', 'like', "%{$accountName}%");
            })
            ->value('id');
    }
}
