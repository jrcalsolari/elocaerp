<?php

namespace App\Ai\Tools\Branches;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\BranchPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Branch;
use App\Services\Organization\BranchService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateBranchTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly BranchPayloadValidator $validator,
        private readonly BranchService $branchService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza filial existente. branch_id via LookupBranchesTool ou entities.branch.id.';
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
        if ($error = $this->checkPermission('branches.update')) {
            return $error;
        }

        $branchId = (string) $request->string('branch_id');

        if ($branchId === '' || ! Str::isUuid($branchId)) {
            $stored = $this->context->branchEntity()['id'] ?? null;
            $branchId = is_string($stored) ? $stored : '';
        }

        $branch = Branch::query()->find($branchId);

        if (! $branch) {
            return $this->json(['error' => 'Filial não encontrada.']);
        }

        $payload = $request->array('payload');
        $validation = $this->validator->validateForUpdate($branch, $payload);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $updated = $this->branchService->update($branch, $validation['payload']);

        return $this->json([
            'success' => true,
            'branch_id' => $updated->id,
            'name' => $updated->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'branch_id' => $updated->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->string()->description('UUID da filial'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('branches.update')) {
            return true;
        }

        $branchId = (string) $request->string('branch_id');

        if ($branchId === '' || ! Str::isUuid($branchId)) {
            $stored = $this->context->branchEntity()['id'] ?? null;
            $branchId = is_string($stored) ? $stored : '';
        }

        if (! Branch::query()->find($branchId)) {
            return true;
        }

        $branch = Branch::query()->find($branchId);

        return ! $this->validator->validateForUpdate($branch, $request->array('payload'))['valid'];
    }
}
