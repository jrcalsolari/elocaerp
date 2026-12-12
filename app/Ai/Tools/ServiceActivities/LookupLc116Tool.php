<?php

namespace App\Ai\Tools\ServiceActivities;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\FiscalLc116Service;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupLc116Tool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Consulta o catálogo oficial LC 116 (fiscal_lc116_services) por código ou descrição. '
            .'Use para preencher service_code e description antes de CreateServiceActivityTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.service_activities.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return $this->json(['error' => 'Informe código ou descrição LC 116.']);
        }

        $services = FiscalLc116Service::query()
            ->where('active', true)
            ->where(function ($builder) use ($search) {
                $builder->where('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            })
            ->orderBy('code')
            ->limit(10)
            ->get(['code', 'description', 'pcr_applicable']);

        return $this->json([
            'count' => $services->count(),
            'lc116_services' => $services->map(fn (FiscalLc116Service $service) => [
                'service_code' => $service->code,
                'description' => $service->description,
                'pcr_applicable' => (bool) $service->pcr_applicable,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Código ou descrição LC 116')->required(),
        ];
    }
}
