<?php

namespace App\Ai\Tools\OperationNatures;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\OperationNature;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryOperationNaturesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Consulta naturezas de operação. Requer permissão fiscal.operation_natures.manage.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.operation_natures.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $activeOnly = $request->boolean('active_only', false);
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);

        $query = OperationNature::query()->with('taxGroup:id,name');

        if ($search !== '') {
            $query->search($search);
        }

        if ($activeOnly) {
            $query->where('active', true);
        }

        $total = (clone $query)->count();

        $natures = $query
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'pattern', 'direction', 'tax_group_id', 'cfop_internal', 'cfop_interstate', 'active']);

        return $this->json([
            'total' => $total,
            'showing' => $natures->count(),
            'operation_natures' => $natures->map(fn (OperationNature $nature) => [
                'id' => $nature->id,
                'name' => $nature->name,
                'pattern' => $nature->pattern,
                'direction' => $nature->direction,
                'tax_group_id' => $nature->tax_group_id,
                'tax_group_name' => $nature->taxGroup?->name,
                'cfop_internal' => $nature->cfop_internal,
                'cfop_interstate' => $nature->cfop_interstate,
                'active' => $nature->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Termo de busca (nome, padrão, CFOP)'),
            'active_only' => $schema->boolean()->description('Somente naturezas ativas'),
            'limit' => $schema->integer()->description('Máximo de registros (1-25, padrão 10)'),
        ];
    }
}
