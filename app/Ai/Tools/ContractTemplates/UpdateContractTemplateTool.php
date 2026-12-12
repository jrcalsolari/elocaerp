<?php

namespace App\Ai\Tools\ContractTemplates;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ContractTemplatePayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ContractTemplate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateContractTemplateTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ContractTemplatePayloadValidator $validator,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza modelo de contrato. contract_template_id via QueryContractTemplatesTool ou entities.contract_template.id.';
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
        if ($error = $this->checkPermission('fiscal.contract_templates.update')) {
            return $error;
        }

        $contractTemplateId = (string) $request->string('contract_template_id');

        if ($contractTemplateId === '' || ! Str::isUuid($contractTemplateId)) {
            $stored = $this->context->contractTemplateEntity()['id'] ?? null;
            $contractTemplateId = is_string($stored) ? $stored : '';
        }

        $template = ContractTemplate::query()->find($contractTemplateId);

        if (! $template) {
            return $this->json(['error' => 'Modelo de contrato não encontrado.']);
        }

        $validation = $this->validator->validateForUpdate($request->array('payload'));

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $template->update($validation['payload']);

        return $this->json([
            'success' => true,
            'contract_template_id' => $template->id,
            'name' => $template->fresh()->name,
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
            'contract_template_id' => $schema->string()->description('UUID do modelo'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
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
