<?php

namespace App\Ai\Tools\ServiceActivities;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ServiceActivity;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryServiceActivitiesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista atividades de serviço cadastradas. Use antes de criar para evitar código duplicado.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.service_activities.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $activeOnly = $request->boolean('active_only', false);
        $query = ServiceActivity::query()->orderBy('description');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('service_code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($activeOnly) {
            $query->where('active', true);
        }

        $total = (clone $query)->count();
        $activities = $query->limit(25)->get(['id', 'service_code', 'description', 'iss_rate', 'active']);

        return $this->json([
            'total' => $total,
            'showing' => $activities->count(),
            'activities' => $activities->map(fn (ServiceActivity $activity) => [
                'id' => $activity->id,
                'service_code' => $activity->service_code,
                'description' => $activity->description,
                'iss_rate' => $activity->iss_rate,
                'active' => (bool) $activity->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por código LC 116 ou descrição'),
            'active_only' => $schema->boolean()->description('Somente atividades ativas'),
        ];
    }
}
