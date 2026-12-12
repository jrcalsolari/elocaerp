<?php

namespace App\Ai\Tools\PdvScales;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\PdvScale;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryPdvScalesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista balanças PDV cadastradas.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_scales.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $query = PdvScale::query()->withCount('channels')->orderBy('name');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%");
            });
        }

        $scales = $query->limit(25)->get();

        return $this->json([
            'total' => $scales->count(),
            'scales' => $scales->map(fn (PdvScale $scale) => [
                'id' => $scale->id,
                'name' => $scale->name,
                'model' => $scale->model,
                'protocol' => $scale->protocol,
                'channels_count' => $scale->channels_count,
                'active' => (bool) $scale->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por nome ou modelo'),
        ];
    }
}
