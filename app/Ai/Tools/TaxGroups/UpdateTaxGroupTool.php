<?php

namespace App\Ai\Tools\TaxGroups;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\TaxGroupPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\TaxGroup;
use App\Services\Fiscal\TaxGroupRulesService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateTaxGroupTool implements Approvable, Tool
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
        return 'Atualiza grupo tributário e regras. tax_group_id via QueryTaxGroupsTool ou entities.tax_group.id.';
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

        $payload = $request->array('payload');
        $validation = $this->validator->validateForUpdate($payload);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $validated = $validation['payload'];

        if (! empty($validated['is_default'])) {
            TaxGroup::query()->where('id', '!=', $taxGroup->id)->update(['is_default' => false]);
        }

        $meta = Arr::only($validated, ['name', 'description', 'is_default', 'active']);

        if ($meta !== []) {
            $taxGroup->update($meta);
        }

        $this->rulesService->sync($taxGroup, $validated);

        return $this->json([
            'success' => true,
            'tax_group_id' => $taxGroup->id,
            'name' => $taxGroup->fresh()->name,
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
            'tax_group_id' => $schema->string()->description('UUID do grupo tributário'),
            'payload' => $schema->object()->description('Campos e regras a alterar')->required(),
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

        return ! $this->validator->validateForUpdate($request->array('payload'))['valid'];
    }
}
