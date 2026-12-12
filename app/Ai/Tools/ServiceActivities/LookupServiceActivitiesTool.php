<?php

namespace App\Ai\Tools\ServiceActivities;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ServiceActivity;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupServiceActivitiesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Busca atividades de serviço por código LC 116 ou descrição. '
            .'Retorna { count, activities[] com id, service_code, description }.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.service_activities.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return $this->json(['error' => 'Informe um termo de busca.']);
        }

        $activities = ServiceActivity::query()
            ->where(function ($builder) use ($search) {
                $builder->where('service_code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            })
            ->limit(10)
            ->get(['id', 'service_code', 'description', 'iss_rate', 'active']);

        return $this->json([
            'count' => $activities->count(),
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
            'search' => $schema->string()->description('Código LC 116 ou descrição')->required(),
        ];
    }
}
