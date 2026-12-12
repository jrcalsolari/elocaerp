<?php

namespace App\Ai\Tools\ServiceActivities;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\ServiceActivity;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteServiceActivityTool implements Approvable, Tool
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
        return 'Exclui atividade de serviço. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.service_activities.delete')) {
            return $error;
        }

        $activityId = (string) $request->string('service_activity_id');

        if ($activityId === '' || ! Str::isUuid($activityId)) {
            $stored = $this->context->serviceActivityEntity()['id'] ?? null;
            $activityId = is_string($stored) ? $stored : '';
        }

        if ($activityId === '' || ! Str::isUuid($activityId)) {
            return $this->json(['error' => 'service_activity_id inválido.']);
        }

        $activity = ServiceActivity::query()->find($activityId);

        if (! $activity) {
            return $this->json(['error' => 'Atividade de serviço não encontrada.']);
        }

        try {
            app(EntityDeletionService::class)->delete($activity);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'service_activity_id' => $activity->id,
            'name' => $activity->description,
            'description' => $activity->description,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_activity_id' => $schema->string()->description('UUID da atividade')->required(),
        ];
    }
}
