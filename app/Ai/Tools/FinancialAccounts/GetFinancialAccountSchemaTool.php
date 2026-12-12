<?php

namespace App\Ai\Tools\FinancialAccounts;

use App\Ai\Catalog\FinancialAccountAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetFinancialAccountSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly FinancialAccountAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema de contas financeiras.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.financial_accounts.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
