<?php

namespace App\Ai\Tools\ContractTemplates;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ContractTemplate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryContractTemplatesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Consulta modelos de contrato cadastrados.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.contract_templates.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $activeOnly = $request->boolean('active_only', false);
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);

        $query = ContractTemplate::query();

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($activeOnly) {
            $query->where('active', true);
        }

        $total = (clone $query)->count();

        $templates = $query
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'type', 'active']);

        return $this->json([
            'total' => $total,
            'showing' => $templates->count(),
            'contract_templates' => $templates->map(fn (ContractTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'type' => $template->type,
                'active' => $template->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Termo de busca (nome)'),
            'active_only' => $schema->boolean()->description('Somente modelos ativos'),
            'limit' => $schema->integer()->description('Máximo de registros (1-25, padrão 10)'),
        ];
    }
}
