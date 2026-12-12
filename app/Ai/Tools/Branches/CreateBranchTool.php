<?php

namespace App\Ai\Tools\Branches;

use App\Ai\Support\BranchPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Branch;
use App\Services\Organization\BranchService;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateBranchTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly BranchPayloadValidator $validator,
        private readonly BranchService $branchService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra filial nova. Consulte GetBranchSchemaTool. '
            .'LookupBranchesTool(documento) detecta duplicata. LookupCnpjTool enriquece dados. Payload válido gera preview; confirmação na UI.';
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
        if ($error = $this->checkPermission('branches.create')) {
            return $error;
        }

        $payload = $request->array('payload');

        if ($blocker = $this->duplicateDocumentBlocker($payload)) {
            return $this->json($blocker);
        }

        $validation = $this->validator->validateForCreate($payload);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $branch = $this->branchService->create($validation['payload']);

        return $this->json([
            'success' => true,
            'branch_id' => $branch->id,
            'name' => $branch->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'branch_id' => $branch->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados da filial')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('branches.create')) {
            return true;
        }

        $payload = $request->array('payload');

        if ($this->duplicateDocumentBlocker($payload) !== null) {
            return true;
        }

        return ! $this->validator->validateForCreate($payload)['valid'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function duplicateDocumentBlocker(array $payload): ?array
    {
        $document = trim((string) ($payload['document'] ?? ''));

        if ($document === '') {
            return null;
        }

        $digits = BrazilianInputNormalizer::digitsOnly($document);

        if ($digits === null) {
            return null;
        }

        $existing = Branch::query()->where('document_digits', $digits)->first();

        if (! $existing) {
            return null;
        }

        return [
            'error' => 'Já existe filial com este CNPJ.',
            'existing_branch_id' => $existing->id,
            'existing_branch_name' => $existing->name,
            'suggestion' => 'Use UpdateBranchTool para alterar o cadastro existente.',
        ];
    }
}
