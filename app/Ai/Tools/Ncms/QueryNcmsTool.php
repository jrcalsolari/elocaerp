<?php

namespace App\Ai\Tools\Ncms;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Ncm;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryNcmsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Consulta NCMs cadastrados. OBRIGATÓRIO para listar/contar. Requer permissão fiscal.ncms.manage.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.ncms.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);

        $query = Ncm::query();

        if ($search !== '') {
            $query->search($search);
        }

        $total = (clone $query)->count();

        $ncms = $query
            ->orderBy('code')
            ->limit($limit)
            ->get(['id', 'code', 'description', 'start_date', 'end_date', 'synced_at']);

        return $this->json([
            'total' => $total,
            'showing' => $ncms->count(),
            'ncms' => $ncms->map(fn (Ncm $ncm) => [
                'id' => $ncm->id,
                'code' => $ncm->formatted_code,
                'description' => $ncm->description,
                'start_date' => $ncm->start_date?->format('Y-m-d'),
                'end_date' => $ncm->end_date?->format('Y-m-d'),
                'synced_at' => $ncm->synced_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Termo de busca (código ou descrição)'),
            'limit' => $schema->integer()->description('Máximo de registros (1-25, padrão 10)'),
        ];
    }
}
