<?php

namespace App\Ai\Tools\Ncms;

use App\Ai\Support\NcmPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Ncm;
use App\Services\Integrations\BrasilApiNcmService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateNcmTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly NcmPayloadValidator $validator,
        private readonly BrasilApiNcmService $brasilApi,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra NCM. LookupNcmsTool evita duplicata. Descrição vazia consulta BrasilAPI. Confirmação na UI.';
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
        if ($error = $this->checkPermission('fiscal.ncms.create')) {
            return $error;
        }

        $payload = $request->array('payload');

        if ($blocker = $this->duplicateCodeBlocker($payload)) {
            return $this->json($blocker);
        }

        $validation = $this->validator->validateForCreate($payload);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $data = $validation['payload'];
        $trashed = Ncm::withTrashed()->where('code', $data['code'])->first();

        if ($trashed !== null && $trashed->trashed()) {
            $trashed->restore();
            $trashed->update($data);
            $ncm = $trashed->fresh();
        } else {
            if (($data['description'] ?? '') === '') {
                $remote = $this->brasilApi->lookup($data['code']);

                if ($remote !== null) {
                    $data = array_merge($data, $remote);
                }
            }

            $ncm = Ncm::query()->create($data);
        }

        return $this->json([
            'success' => true,
            'ncm_id' => $ncm->id,
            'code' => $ncm->formatted_code,
            'description' => $ncm->description,
            'preview' => $this->validator->previewRows($data),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'ncm_id' => $ncm->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados do NCM')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('fiscal.ncms.create')) {
            return true;
        }

        $payload = $request->array('payload');

        if ($this->duplicateCodeBlocker($payload) !== null) {
            return true;
        }

        return ! $this->validator->validateForCreate($payload)['valid'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function duplicateCodeBlocker(array $payload): ?array
    {
        $code = Ncm::normalizeCode((string) ($payload['code'] ?? ''));

        if ($code === null) {
            return null;
        }

        $existing = Ncm::query()->where('code', $code)->first();

        if (! $existing) {
            return null;
        }

        return [
            'error' => 'Já existe NCM com este código.',
            'existing_ncm_id' => $existing->id,
            'existing_description' => $existing->description,
            'suggestion' => 'Use UpdateNcmTool para alterar o cadastro existente.',
        ];
    }
}
