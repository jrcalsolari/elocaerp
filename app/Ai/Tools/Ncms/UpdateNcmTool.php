<?php

namespace App\Ai\Tools\Ncms;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\NcmPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Ncm;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateNcmTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly NcmPayloadValidator $validator,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza NCM. ncm_id via LookupNcmsTool ou entities.ncm.id.';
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
        if ($error = $this->checkPermission('fiscal.ncms.update')) {
            return $error;
        }

        $ncmId = (string) $request->string('ncm_id');

        if ($ncmId === '' || ! Str::isUuid($ncmId)) {
            $stored = $this->context->ncmEntity()['id'] ?? null;
            $ncmId = is_string($stored) ? $stored : '';
        }

        $ncm = Ncm::query()->find($ncmId);

        if (! $ncm) {
            return $this->json(['error' => 'NCM não encontrado.']);
        }

        $validation = $this->validator->validateForUpdate($request->array('payload'));

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $ncm->update($validation['payload']);

        return $this->json([
            'success' => true,
            'ncm_id' => $ncm->id,
            'code' => $ncm->fresh()->formatted_code,
            'description' => $ncm->description,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'ncm_id' => $ncm->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ncm_id' => $schema->string()->description('UUID do NCM'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('fiscal.ncms.update')) {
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
