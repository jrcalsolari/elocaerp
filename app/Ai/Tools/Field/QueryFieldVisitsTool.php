<?php

namespace App\Ai\Tools\Field;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\FieldVisit;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryFieldVisitsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista visitas de campo agendadas ou pendentes (Field Service).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('field.visits.view')) {
            return $error;
        }

        $query = FieldVisit::query()
            ->with(['serviceOrder:id,number', 'responsibleTechnician.partner:id,name'])
            ->whereNull('archived_at')
            ->orderBy('scheduled_at');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->string('status'));
        }

        if ($request->filled('date')) {
            $query->whereDate('scheduled_at', (string) $request->string('date'));
        }

        $total = (clone $query)->count();
        StatusDefinitionJoin::addLabelSelect($query, EntityType::FieldVisit);
        $visits = $query->limit(25)->get();

        return $this->json([
            'total' => $total,
            'visits' => $visits->map(fn (FieldVisit $visit) => [
                'id' => $visit->id,
                'status' => $visit->status,
                'status_label' => $visit->getAttribute('status_label') ?? $visit->status,
                'scheduled_at' => $visit->scheduled_at?->toIso8601String(),
                'service_order_number' => $visit->serviceOrder?->number,
                'technician' => $visit->responsibleTechnician?->partner?->name,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->description('Filtrar por situação da visita'),
            'date' => $schema->string()->description('Data de agendamento (YYYY-MM-DD)'),
        ];
    }
}
