<?php

namespace App\Ai\Tools\OperationNatures;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\OperationNature;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteOperationNatureTool implements Approvable, Tool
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
        return 'Exclui natureza de operação. Confirmação na UI.';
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
        if ($error = $this->checkPermission('fiscal.operation_natures.delete')) {
            return $error;
        }

        $operationNatureId = (string) $request->string('operation_nature_id');

        if ($operationNatureId === '' || ! Str::isUuid($operationNatureId)) {
            $stored = $this->context->operationNatureEntity()['id'] ?? null;
            $operationNatureId = is_string($stored) ? $stored : '';
        }

        if ($operationNatureId === '' || ! Str::isUuid($operationNatureId)) {
            return $this->json(['error' => 'operation_nature_id inválido.']);
        }

        $nature = OperationNature::query()->find($operationNatureId);

        if (! $nature) {
            return $this->json(['error' => 'Natureza de operação não encontrada.']);
        }

        $name = $nature->name;

        try {
            app(EntityDeletionService::class)->delete($nature);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'operation_nature_id' => $operationNatureId,
            'name' => $name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'operation_nature_id' => $schema->string()->description('UUID da natureza de operação')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('fiscal.operation_natures.delete')) {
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
