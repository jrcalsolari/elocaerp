<?php

namespace App\Ai\Tools\ServiceActivities;

use App\Ai\Support\ServiceActivityPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ServiceActivity;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateServiceActivityTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly ServiceActivityPayloadValidator $validator,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra atividade de serviço fiscal. Consulte GetServiceActivitySchemaTool. '
            .'LookupServiceActivitiesTool evita duplicata de código. Confirmação na UI.';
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
        if ($error = $this->checkPermission('fiscal.service_activities.create')) {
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

        $activity = ServiceActivity::query()->create($validation['payload']);

        return $this->json([
            'success' => true,
            'service_activity_id' => $activity->id,
            'name' => $activity->description,
            'description' => $activity->description,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'service_activity_id' => $activity->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados da atividade fiscal')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('fiscal.service_activities.create')) {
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
        $code = trim((string) ($payload['service_code'] ?? ''));

        if ($code === '') {
            return null;
        }

        $existing = ServiceActivity::query()->where('service_code', $code)->first();

        if (! $existing) {
            return null;
        }

        return [
            'error' => 'Já existe atividade com este código LC 116.',
            'existing_service_activity_id' => $existing->id,
            'existing_description' => $existing->description,
            'suggestion' => 'Use UpdateServiceActivityTool para alterar o cadastro existente.',
        ];
    }
}
