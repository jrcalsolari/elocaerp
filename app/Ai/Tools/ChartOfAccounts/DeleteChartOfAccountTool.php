<?php

namespace App\Ai\Tools\ChartOfAccounts;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\ChartOfAccounts\Concerns\ResolvesChartOfAccounts;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ChartOfAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteChartOfAccountTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;
    use ResolvesChartOfAccounts;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui conta contábil. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.chart_of_accounts.delete')) {
            return $error;
        }

        $account = $this->resolveChartOfAccount($request, $this->context);

        if (! $account instanceof ChartOfAccount) {
            return $account;
        }

        $name = $account->name;
        $code = $account->code;
        $accountId = $account->id;
        $account->delete();

        return $this->json([
            'success' => true,
            'chart_of_account_id' => $accountId,
            'name' => $name,
            'code' => $code,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'chart_of_account_id' => $schema->string()->description('UUID da conta'),
            'code' => $schema->string()->description('Código alternativo para localizar'),
        ];
    }
}
