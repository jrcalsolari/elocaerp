<?php

namespace App\Ai\Tools\FinancialAccounts\Concerns;

use App\Ai\Support\AiAssistantContext;
use App\Models\FinancialAccount;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

trait ResolvesFinancialAccounts
{
    protected function resolveFinancialAccount(Request $request, AiAssistantContext $context): FinancialAccount|string
    {
        $accountId = (string) $request->string('financial_account_id');

        if ($accountId === '' || ! Str::isUuid($accountId)) {
            $stored = $context->financialAccountEntity()['id'] ?? null;
            $accountId = is_string($stored) ? $stored : '';
        }

        if ($accountId !== '' && Str::isUuid($accountId)) {
            $account = FinancialAccount::query()->find($accountId);

            if ($account) {
                return $account;
            }
        }

        $name = trim((string) $request->string('name'));

        if ($name !== '') {
            $account = FinancialAccount::query()->where('name', $name)->first();

            if ($account) {
                return $account;
            }
        }

        return $this->json(['error' => 'Conta financeira não encontrada. Use QueryFinancialAccountsTool.']);
    }
}
