<?php

namespace App\Ai\Tools\Branches;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\Branch;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteBranchTool implements Approvable, Tool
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
        return 'Exclui filial. branch_id via LookupBranchesTool ou entities.branch.id. Matriz não pode ser excluída. Confirmação na UI.';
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
        if ($error = $this->checkPermission('branches.delete')) {
            return $error;
        }

        $branchId = (string) $request->string('branch_id');

        if ($branchId === '' || ! Str::isUuid($branchId)) {
            $stored = $this->context->branchEntity()['id'] ?? null;
            $branchId = is_string($stored) ? $stored : '';
        }

        if ($branchId === '' || ! Str::isUuid($branchId)) {
            return $this->json(['error' => 'branch_id inválido.']);
        }

        $branch = Branch::query()->find($branchId);

        if (! $branch) {
            return $this->json(['error' => 'Filial não encontrada.']);
        }

        if ($branch->is_main) {
            return $this->json(['error' => 'A filial matriz não pode ser excluída.']);
        }

        $name = $branch->name;

        try {
            app(EntityDeletionService::class)->delete($branch);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'branch_id' => $branchId,
            'name' => $name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->string()->description('UUID da filial')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('branches.delete')) {
            return true;
        }

        $branchId = (string) $request->string('branch_id');

        if ($branchId === '' || ! Str::isUuid($branchId)) {
            $stored = $this->context->branchEntity()['id'] ?? null;
            $branchId = is_string($stored) ? $stored : '';
        }

        $branch = Branch::query()->find($branchId);

        if (! $branch) {
            return true;
        }

        return $branch->is_main;
    }
}
