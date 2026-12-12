<?php

namespace App\Ai\Tools\Branches;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Branch;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupBranchesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Busca filiais por nome, fantasia ou CNPJ. Retorna { count, branches[] com id, name, document }. '
            .'Use para resolver branch_id antes de update/delete ou verificar duplicata de CNPJ.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('branches.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return $this->json(['error' => 'Informe um termo de busca.']);
        }

        $digits = BrazilianInputNormalizer::digitsOnly($search);

        $query = Branch::query();

        if ($digits !== null && strlen($digits) >= 11) {
            $query->where('document_digits', $digits);
        } else {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('trade_name', 'like', "%{$search}%")
                    ->orWhere('document', 'like', "%{$search}%");
            });
        }

        $branches = $query
            ->limit(10)
            ->get(['id', 'name', 'trade_name', 'document', 'active', 'is_main']);

        return $this->json([
            'count' => $branches->count(),
            'branches' => $branches->map(fn (Branch $branch) => [
                'id' => $branch->id,
                'name' => $branch->name,
                'trade_name' => $branch->trade_name,
                'document' => $branch->document,
                'active' => $branch->active,
                'is_main' => $branch->is_main,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Nome, fantasia ou CNPJ da filial')->required(),
        ];
    }
}
