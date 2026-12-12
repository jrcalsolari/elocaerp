<?php

namespace App\Ai\Tools\Ncms;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Ncm;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupNcmsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Busca NCMs por código ou descrição. Retorna { count, ncms[] com id, code, description }.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.ncms.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return $this->json(['error' => 'Informe um termo de busca.']);
        }

        $ncms = Ncm::query()
            ->search($search)
            ->orderBy('code')
            ->limit(10)
            ->get(['id', 'code', 'description']);

        return $this->json([
            'count' => $ncms->count(),
            'ncms' => $ncms->map(fn (Ncm $ncm) => [
                'id' => $ncm->id,
                'code' => $ncm->formatted_code,
                'description' => $ncm->description,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Código NCM ou descrição')->required(),
        ];
    }
}
