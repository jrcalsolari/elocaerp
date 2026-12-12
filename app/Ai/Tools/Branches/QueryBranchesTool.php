<?php

namespace App\Ai\Tools\Branches;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Branch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryBranchesTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Consulta o cadastro de filiais do tenant. '
            .'OBRIGATÓRIO para "quantas filiais existem?", "filiais ativas", "listar filiais". '
            .'Nunca invente o total — sempre chame esta tool. '
            .'Requer permissão branches.manage.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('branches.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $activeOnly = $request->boolean('active_only', false);
        $mainOnly = $request->boolean('main_only', false);
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);

        $query = Branch::query();

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('trade_name', 'like', "%{$search}%")
                    ->orWhere('document', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($activeOnly) {
            $query->where('active', true);
        }

        if ($mainOnly) {
            $query->where('is_main', true);
        }

        $total = (clone $query)->count();

        $branches = $query
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'trade_name', 'document', 'active', 'is_main']);

        return $this->json([
            'total' => $total,
            'showing' => $branches->count(),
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
            'search' => $schema->string()->description('Termo de busca (nome, fantasia, CNPJ, e-mail)'),
            'active_only' => $schema->boolean()->description('Somente filiais ativas'),
            'main_only' => $schema->boolean()->description('Somente matriz'),
            'limit' => $schema->integer()->description('Máximo de registros (1-25, padrão 10)'),
        ];
    }
}
