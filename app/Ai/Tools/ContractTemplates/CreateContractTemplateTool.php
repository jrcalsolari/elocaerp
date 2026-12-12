<?php

namespace App\Ai\Tools\ContractTemplates;

use App\Ai\Support\ContractTemplatePayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ContractTemplate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateContractTemplateTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly ContractTemplatePayloadValidator $validator,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra modelo de contrato. Consulte GetContractTemplateSchemaTool. Confirmação na UI.';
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
        if ($error = $this->checkPermission('fiscal.contract_templates.create')) {
            return $error;
        }

        $validation = $this->validator->validateForCreate($request->array('payload'));

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $template = ContractTemplate::query()->create($validation['payload']);

        return $this->json([
            'success' => true,
            'contract_template_id' => $template->id,
            'name' => $template->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'contract_template_id' => $template->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados do modelo de contrato')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        return ! $this->validator->validateForCreate($request->array('payload'))['valid'];
    }
}
