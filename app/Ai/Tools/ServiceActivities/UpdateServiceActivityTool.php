<?php

namespace App\Ai\Tools\ServiceActivities;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ServiceActivityPayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ServiceActivity;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateServiceActivityTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ServiceActivityPayloadValidator $validator,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza atividade de serviço. service_activity_id via LookupServiceActivitiesTool ou entities.service_activity.id.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.service_activities.update')) {
            return $error;
        }

        $activityId = (string) $request->string('service_activity_id');

        if ($activityId === '' || ! Str::isUuid($activityId)) {
            $stored = $this->context->serviceActivityEntity()['id'] ?? null;
            $activityId = is_string($stored) ? $stored : '';
        }

        $activity = ServiceActivity::query()->find($activityId);

        if (! $activity) {
            return $this->json(['error' => 'Atividade de serviço não encontrada.']);
        }

        $validation = $this->validator->validateForUpdate($request->array('payload'));

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $activity->update($validation['payload']);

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
            'service_activity_id' => $schema->string()->description('UUID da atividade'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
        ];
    }
}
