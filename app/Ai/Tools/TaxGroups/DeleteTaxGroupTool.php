<?php

namespace App\Ai\Tools\TaxGroups;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\TaxGroup;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteTaxGroupTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui grupo tributário. tax_group_id via QueryTaxGroupsTool ou entities.tax_group.id. Confirmação na UI.';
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
        if ($error = $this->checkPermission('fiscal.tax_groups.delete')) {
            return $error;
        }

        $taxGroupId = (string) $request->string('tax_group_id');

        if ($taxGroupId === '' || ! Str::isUuid($taxGroupId)) {
            $stored = $this->context->taxGroupEntity()['id'] ?? null;
            $taxGroupId = is_string($stored) ? $stored : '';
        }

        if ($taxGroupId === '' || ! Str::isUuid($taxGroupId)) {
            return $this->json(['error' => 'tax_group_id inválido.']);
        }

        $taxGroup = TaxGroup::query()->find($taxGroupId);

        if (! $taxGroup) {
            return $this->json(['error' => 'Grupo tributário não encontrado.']);
        }

        $name = $taxGroup->name;

        try {
            app(EntityDeletionService::class)->delete($taxGroup);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'tax_group_id' => $taxGroupId,
            'name' => $name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tax_group_id' => $schema->string()->description('UUID do grupo tributário')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('fiscal.tax_groups.delete')) {
            return true;
        }

        $taxGroupId = (string) $request->string('tax_group_id');

        if ($taxGroupId === '' || ! Str::isUuid($taxGroupId)) {
            $stored = $this->context->taxGroupEntity()['id'] ?? null;
            $taxGroupId = is_string($stored) ? $stored : '';
        }

        return ! TaxGroup::query()->find($taxGroupId);
    }
}
