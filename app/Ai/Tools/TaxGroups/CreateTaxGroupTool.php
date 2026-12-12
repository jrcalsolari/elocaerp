<?php

namespace App\Ai\Tools\TaxGroups;

use App\Ai\Support\TaxGroupPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\TaxGroup;
use App\Services\Fiscal\TaxGroupRulesService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateTaxGroupTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly TaxGroupPayloadValidator $validator,
        private readonly TaxGroupRulesService $rulesService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra grupo tributário com regras. Consulte GetTaxGroupSchemaTool. Confirmação na UI.';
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
        if ($error = $this->checkPermission('fiscal.tax_groups.create')) {
            return $error;
        }

        $payload = $request->array('payload');
        $validation = $this->validator->validateForCreate($payload);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $validated = $validation['payload'];

        if (! empty($validated['is_default'])) {
            TaxGroup::query()->update(['is_default' => false]);
        }

        $taxGroup = TaxGroup::query()->create(
            Arr::only($validated, ['name', 'description', 'is_default', 'active']),
        );

        $this->rulesService->sync($taxGroup, $validated);

        return $this->json([
            'success' => true,
            'tax_group_id' => $taxGroup->id,
            'name' => $taxGroup->name,
            'preview' => $this->validator->previewRows($validated),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'tax_group_id' => $taxGroup->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados do grupo e regras tributárias')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('fiscal.tax_groups.create')) {
            return true;
        }

        return ! $this->validator->validateForCreate($request->array('payload'))['valid'];
    }
}
