<?php

namespace App\Ai\Tools\FinancialAccounts;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\FinancialAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryFinancialAccountsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista contas financeiras cadastradas (bancos, caixas).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.financial_accounts.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $query = FinancialAccount::query()->orderBy('name');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('bank_code', 'like', "%{$search}%")
                    ->orWhere('agency', 'like', "%{$search}%")
                    ->orWhere('account_number', 'like', "%{$search}%");
            });
        }

        $accounts = $query->limit(25)->get(['id', 'name', 'type', 'bank_code', 'agency', 'account_number', 'active']);

        return $this->json([
            'total' => $accounts->count(),
            'financial_accounts' => $accounts->map(fn (FinancialAccount $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'type' => $account->type,
                'bank_code' => $account->bank_code,
                'agency' => $account->agency,
                'account_number' => $account->account_number,
                'active' => (bool) $account->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por nome, banco ou agência'),
        ];
    }
}
