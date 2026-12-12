<?php

namespace App\Ai\Tools\ChartOfAccounts;

use App\Ai\Catalog\ChartOfAccountAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetChartOfAccountSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ChartOfAccountAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema do plano de contas (code, name, type, parent, active).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.chart_of_accounts.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
