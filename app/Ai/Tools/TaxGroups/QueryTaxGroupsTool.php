<?php

namespace App\Ai\Tools\TaxGroups;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\TaxGroup;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryTaxGroupsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Consulta grupos tributários do tenant. '
            .'OBRIGATÓRIO para listar/contar grupos. Requer permissão fiscal.tax_groups.manage.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.tax_groups.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $activeOnly = $request->boolean('active_only', false);
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);

        $query = TaxGroup::query();

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($activeOnly) {
            $query->where('active', true);
        }

        $total = (clone $query)->count();

        $groups = $query
            ->withCount([
                'ipiRules as ipi_scoped_count' => fn ($builder) => $builder->where(fn ($nested) => $nested
                    ->whereNotNull('branch_id')
                    ->orWhereHas('operationNatures')),
                'pisRules as pis_scoped_count' => fn ($builder) => $builder->where(fn ($nested) => $nested
                    ->whereNotNull('branch_id')
                    ->orWhereHas('operationNatures')),
                'cofinsRules as cofins_scoped_count' => fn ($builder) => $builder->where(fn ($nested) => $nested
                    ->whereNotNull('branch_id')
                    ->orWhereHas('operationNatures')),
                'ibsCbsRules as ibs_scoped_count' => fn ($builder) => $builder->where(fn ($nested) => $nested
                    ->whereNotNull('branch_id')
                    ->orWhereHas('operationNatures')),
                'icmsRules as icms_scoped_count' => fn ($builder) => $builder->where(fn ($nested) => $nested
                    ->whereNotNull('branch_id')
                    ->orWhereHas('operationNatures')
                    ->orWhere(fn ($state) => $state->whereNotNull('state_code')->where('state_code', '!=', ''))),
            ])
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'description', 'is_default', 'active']);

        return $this->json([
            'total' => $total,
            'showing' => $groups->count(),
            'tax_groups' => $groups->map(fn (TaxGroup $group) => [
                'id' => $group->id,
                'name' => $group->name,
                'description' => $group->description,
                'is_default' => $group->is_default,
                'active' => $group->active,
                'scoped_rule_count' => (int) $group->ipi_scoped_count
                    + (int) $group->pis_scoped_count
                    + (int) $group->cofins_scoped_count
                    + (int) $group->ibs_scoped_count
                    + (int) $group->icms_scoped_count,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Termo de busca (nome, descrição)'),
            'active_only' => $schema->boolean()->description('Somente grupos ativos'),
            'limit' => $schema->integer()->description('Máximo de registros (1-25, padrão 10)'),
        ];
    }
}
