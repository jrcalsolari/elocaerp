<?php

namespace App\Ai\Tools\TaxGroups;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\TaxGroupPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\TaxGroup;
use App\Services\Fiscal\TaxGroupRulesService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateTaxGroupRulesTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly TaxGroupPayloadValidator $validator,
        private readonly TaxGroupRulesService $rulesService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza regras tributárias: gerais (icms, ipi, pis, cofins, ibs_cbs) e por escopo (*_scoped_rules, state_rules com branch_id e operation_nature_ids ou nomes). Precedência RN-FAT-47. Confirmação na UI.';
    }

    public function shouldRequestApproval(Request $request): ?Approval
    {
        if ($this->mustExecuteImmediately($request)) {
            return null;
        }

        return $this->approvalRequirement ?? Approval::required();
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.tax_groups.update')) {
            return $error;
        }

        $taxGroupId = (string) $request->string('tax_group_id');

        if ($taxGroupId === '' || ! Str::isUuid($taxGroupId)) {
            $stored = $this->context->taxGroupEntity()['id'] ?? null;
            $taxGroupId = is_string($stored) ? $stored : '';
        }

        $taxGroup = TaxGroup::query()->find($taxGroupId);

        if (! $taxGroup) {
            return $this->json(['error' => 'Grupo tributário não encontrado.']);
        }

        $validation = $this->validator->validateRules($request->array('payload'));

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $this->rulesService->sync($taxGroup, $validation['payload']);

        return $this->json([
            'success' => true,
            'tax_group_id' => $taxGroup->id,
            'name' => $taxGroup->name,
            'preview' => $this->validator->previewRulesApproval($validation['payload'], $taxGroup->id),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'tax_group_id' => $taxGroup->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tax_group_id' => $schema->string()->description('UUID do grupo tributário'),
            'payload' => $schema->object()->description('Regras tributárias (icms, ipi, pis, cofins, ibs_cbs, state_rules)')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('fiscal.tax_groups.update')) {
            return true;
        }

        $taxGroupId = (string) $request->string('tax_group_id');

        if ($taxGroupId === '' || ! Str::isUuid($taxGroupId)) {
            $stored = $this->context->taxGroupEntity()['id'] ?? null;
            $taxGroupId = is_string($stored) ? $stored : '';
        }

        if (! TaxGroup::query()->find($taxGroupId)) {
            return true;
        }

        return ! $this->validator->validateRules($request->array('payload'))['valid'];
    }
}
