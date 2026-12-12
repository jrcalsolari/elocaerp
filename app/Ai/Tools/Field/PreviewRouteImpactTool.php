<?php

namespace App\Ai\Tools\Field;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Field\FieldRouteHistoryAnalyticsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class PreviewRouteImpactTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Compara km planejado (OSRM) vs km registrado no GPS para um colaborador em um dia.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('field.visits.view')) {
            return $error;
        }

        $technicianId = (string) $request->string('technician_id');
        $date = (string) $request->string('date');

        return $this->json(app(FieldRouteHistoryAnalyticsService::class)->kmComparisonForDay($technicianId, $date));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'technician_id' => $schema->string()->description('UUID do colaborador'),
            'date' => $schema->string()->description('Data YYYY-MM-DD'),
        ];
    }
}
