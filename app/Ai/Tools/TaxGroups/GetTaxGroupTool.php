<?php

namespace App\Ai\Tools\TaxGroups;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Branch;
use App\Models\OperationNature;
use App\Models\TaxGroup;
use App\Services\Fiscal\TaxGroupRulesService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetTaxGroupTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly TaxGroupRulesService $rulesService,
    ) {}

    public function description(): Stringable|string
    {
        return 'Carrega grupo tributário completo com regras (ICMS, IPI, PIS, COFINS, IBS/CBS, UF). '
            .'Use entities.tax_group.id quando o usuário não citar outro grupo.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.tax_groups.view')) {
            return $error;
        }

        $taxGroupId = (string) $request->string('tax_group_id');

        if ($taxGroupId === '' || ! Str::isUuid($taxGroupId)) {
            $stored = $this->context->taxGroupEntity()['id'] ?? null;
            $taxGroupId = is_string($stored) ? $stored : '';
        }

        if ($taxGroupId === '' || ! Str::isUuid($taxGroupId)) {
            return $this->json(['error' => 'tax_group_id inválido. Use QueryTaxGroupsTool.']);
        }

        $taxGroup = TaxGroup::query()->find($taxGroupId);

        if (! $taxGroup) {
            return $this->json(['error' => 'Grupo tributário não encontrado.']);
        }

        $rules = $this->rulesService->toFormPayload($taxGroup);

        return $this->json([
            'tax_group' => [
                'id' => $taxGroup->id,
                'name' => $taxGroup->name,
                'description' => $taxGroup->description,
                'is_default' => $taxGroup->is_default,
                'active' => $taxGroup->active,
                'rules' => $this->enrichRulesWithScopeNames($rules),
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tax_group_id' => $schema->string()->description('UUID do grupo tributário'),
        ];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function enrichRulesWithScopeNames(array $rules): array
    {
        $scopedKeys = [
            'icms_scoped_rules',
            'ipi_scoped_rules',
            'pis_scoped_rules',
            'cofins_scoped_rules',
            'ibs_cbs_scoped_rules',
            'state_rules',
        ];

        foreach ($scopedKeys as $key) {
            if (! isset($rules[$key]) || ! is_array($rules[$key])) {
                continue;
            }

            $rules[$key] = collect($rules[$key])
                ->map(function (array $row) {
                    if (! empty($row['branch_id'])) {
                        $row['branch_name'] = Branch::query()->whereKey($row['branch_id'])->value('name');
                    }

                    $ids = $row['operation_nature_ids'] ?? [];
                    if ($ids !== []) {
                        $row['operation_nature_names'] = OperationNature::query()
                            ->whereIn('id', $ids)
                            ->orderBy('name')
                            ->pluck('name')
                            ->all();
                    }

                    return $row;
                })
                ->all();
        }

        return $rules;
    }
}
