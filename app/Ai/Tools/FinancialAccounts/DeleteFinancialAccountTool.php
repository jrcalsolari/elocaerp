<?php

namespace App\Ai\Tools\FinancialAccounts;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\FinancialAccounts\Concerns\ResolvesFinancialAccounts;
use App\Models\FinancialAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteFinancialAccountTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;
    use ResolvesFinancialAccounts;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui conta financeira. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.financial_accounts.delete')) {
            return $error;
        }

        $account = $this->resolveFinancialAccount($request, $this->context);

        if (! $account instanceof FinancialAccount) {
            return $account;
        }

        $name = $account->name;
        $accountId = $account->id;
        $account->delete();

        return $this->json([
            'success' => true,
            'financial_account_id' => $accountId,
            'name' => $name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'financial_account_id' => $schema->string()->description('UUID da conta'),
            'name' => $schema->string()->description('Nome alternativo para localizar'),
        ];
    }
}
