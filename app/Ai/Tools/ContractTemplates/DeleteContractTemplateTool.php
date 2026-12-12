<?php

namespace App\Ai\Tools\ContractTemplates;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\ContractTemplate;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteContractTemplateTool implements Approvable, Tool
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
        return 'Exclui modelo de contrato. Confirmação na UI.';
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
        if ($error = $this->checkPermission('fiscal.contract_templates.delete')) {
            return $error;
        }

        $contractTemplateId = (string) $request->string('contract_template_id');

        if ($contractTemplateId === '' || ! Str::isUuid($contractTemplateId)) {
            $stored = $this->context->contractTemplateEntity()['id'] ?? null;
            $contractTemplateId = is_string($stored) ? $stored : '';
        }

        if ($contractTemplateId === '' || ! Str::isUuid($contractTemplateId)) {
            return $this->json(['error' => 'contract_template_id inválido.']);
        }

        $template = ContractTemplate::query()->find($contractTemplateId);

        if (! $template) {
            return $this->json(['error' => 'Modelo de contrato não encontrado.']);
        }

        $name = $template->name;

        try {
            app(EntityDeletionService::class)->delete($template);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'contract_template_id' => $contractTemplateId,
            'name' => $name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'contract_template_id' => $schema->string()->description('UUID do modelo')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        $contractTemplateId = (string) $request->string('contract_template_id');

        if ($contractTemplateId === '' || ! Str::isUuid($contractTemplateId)) {
            $stored = $this->context->contractTemplateEntity()['id'] ?? null;
            $contractTemplateId = is_string($stored) ? $stored : '';
        }

        return ! ContractTemplate::query()->find($contractTemplateId);
    }
}
