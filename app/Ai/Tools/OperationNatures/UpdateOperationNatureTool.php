<?php

namespace App\Ai\Tools\OperationNatures;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\OperationNaturePayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\OperationNature;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateOperationNatureTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly OperationNaturePayloadValidator $validator,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza natureza de operação. operation_nature_id via LookupOperationNaturesTool ou entities.operation_nature.id.';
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
        if ($error = $this->checkPermission('fiscal.operation_natures.update')) {
            return $error;
        }

        $operationNatureId = (string) $request->string('operation_nature_id');

        if ($operationNatureId === '' || ! Str::isUuid($operationNatureId)) {
            $stored = $this->context->operationNatureEntity()['id'] ?? null;
            $operationNatureId = is_string($stored) ? $stored : '';
        }

        $nature = OperationNature::query()->find($operationNatureId);

        if (! $nature) {
            return $this->json(['error' => 'Natureza de operação não encontrada.']);
        }

        $validation = $this->validator->validateForUpdate($request->array('payload'));

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $nature->update($validation['payload']);

        return $this->json([
            'success' => true,
            'operation_nature_id' => $nature->id,
            'name' => $nature->fresh()->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'operation_nature_id' => $nature->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'operation_nature_id' => $schema->string()->description('UUID da natureza de operação'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('fiscal.operation_natures.update')) {
            return true;
        }

        $operationNatureId = (string) $request->string('operation_nature_id');

        if ($operationNatureId === '' || ! Str::isUuid($operationNatureId)) {
            $stored = $this->context->operationNatureEntity()['id'] ?? null;
            $operationNatureId = is_string($stored) ? $stored : '';
        }

        return ! OperationNature::query()->find($operationNatureId);
    }
}
