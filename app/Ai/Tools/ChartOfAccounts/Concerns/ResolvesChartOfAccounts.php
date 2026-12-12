<?php

namespace App\Ai\Tools\ChartOfAccounts\Concerns;

use App\Ai\Support\AiAssistantContext;
use App\Models\ChartOfAccount;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

trait ResolvesChartOfAccounts
{
    protected function resolveChartOfAccount(Request $request, AiAssistantContext $context): ChartOfAccount|string
    {
        $accountId = (string) $request->string('chart_of_account_id');

        if ($accountId === '' || ! Str::isUuid($accountId)) {
            $stored = $context->chartOfAccountEntity()['id'] ?? null;
            $accountId = is_string($stored) ? $stored : '';
        }

        if ($accountId !== '' && Str::isUuid($accountId)) {
            $account = ChartOfAccount::query()->find($accountId);

            if ($account) {
                return $account;
            }
        }

        $code = trim((string) $request->string('code'));

        if ($code !== '') {
            $account = ChartOfAccount::query()->where('code', $code)->first();

            if ($account) {
                return $account;
            }
        }

        return $this->json(['error' => 'Conta contábil não encontrada. Use QueryChartOfAccountsTool.']);
    }

    protected function resolveParentId(Request $request): ?string
    {
        $parentId = (string) $request->string('parent_id');

        if ($parentId !== '' && Str::isUuid($parentId)) {
            return ChartOfAccount::query()->where('id', $parentId)->value('id');
        }

        $parentCode = trim((string) $request->string('parent_code'));

        if ($parentCode !== '') {
            return ChartOfAccount::query()->where('code', $parentCode)->value('id');
        }

        return null;
    }
}
