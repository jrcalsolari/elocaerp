<?php

namespace App\Ai\Tools\Field;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Field\FieldRoutingOrchestrator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class OptimizeFieldRoutesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Gera prévia de roteirização de visitas de campo (ordem sugerida, km e tempo OSRM).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('field.dispatch.view')) {
            return $error;
        }

        $date = (string) $request->string('date');
        $technicianId = $request->filled('technician_id') ? (string) $request->string('technician_id') : null;
        if ($technicianId === null) {
            return $this->json(['error' => 'Informe technician_id.']);
        }

        try {
            $preview = app(FieldRoutingOrchestrator::class)->preview([
                'date' => $date,
                'technician_id' => $technicianId,
                'start_depot' => 'home',
            ]);
        } catch (\Throwable $e) {
            return $this->json(['error' => $e->getMessage()]);
        }

        return $this->json([
            'date' => $preview['date'],
            'changed' => $preview['changed'],
            'suggested_order' => $preview['suggested_order'],
            'metrics' => $preview['metrics'],
            'missing_coords' => $preview['missing_coords'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('Data YYYY-MM-DD'),
            'technician_id' => $schema->string()->description('UUID do colaborador Field'),
        ];
    }
}
