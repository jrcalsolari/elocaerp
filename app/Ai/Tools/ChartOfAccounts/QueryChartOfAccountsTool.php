<?php

namespace App\Ai\Tools\ChartOfAccounts;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ChartOfAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryChartOfAccountsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista contas do plano de contas. Use antes de criar para evitar código duplicado.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.chart_of_accounts.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $query = ChartOfAccount::query()->with('parent:id,code,name')->orderBy('code');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $accounts = $query->limit(25)->get(['id', 'code', 'name', 'type', 'parent_id', 'active']);

        return $this->json([
            'total' => $accounts->count(),
            'accounts' => $accounts->map(fn (ChartOfAccount $account) => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type,
                'parent_code' => $account->parent?->code,
                'active' => (bool) $account->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por código ou nome'),
        ];
    }
}
