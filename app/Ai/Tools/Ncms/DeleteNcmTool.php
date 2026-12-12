<?php

namespace App\Ai\Tools\Ncms;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\Ncm;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteNcmTool implements Approvable, Tool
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
        return 'Exclui NCM (soft delete). ncm_id via LookupNcmsTool ou entities.ncm.id. Confirmação na UI.';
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
        if ($error = $this->checkPermission('fiscal.ncms.delete')) {
            return $error;
        }

        $ncmId = (string) $request->string('ncm_id');

        if ($ncmId === '' || ! Str::isUuid($ncmId)) {
            $stored = $this->context->ncmEntity()['id'] ?? null;
            $ncmId = is_string($stored) ? $stored : '';
        }

        if ($ncmId === '' || ! Str::isUuid($ncmId)) {
            return $this->json(['error' => 'ncm_id inválido.']);
        }

        $ncm = Ncm::query()->find($ncmId);

        if (! $ncm) {
            return $this->json(['error' => 'NCM não encontrado.']);
        }

        $code = $ncm->formatted_code;
        $description = $ncm->description;

        try {
            app(EntityDeletionService::class)->delete($ncm);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'ncm_id' => $ncmId,
            'code' => $code,
            'description' => $description,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ncm_id' => $schema->string()->description('UUID do NCM')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('fiscal.ncms.delete')) {
            return true;
        }

        $ncmId = (string) $request->string('ncm_id');

        if ($ncmId === '' || ! Str::isUuid($ncmId)) {
            $stored = $this->context->ncmEntity()['id'] ?? null;
            $ncmId = is_string($stored) ? $stored : '';
        }

        return ! Ncm::query()->find($ncmId);
    }
}
