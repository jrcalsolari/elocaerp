<?php

namespace App\Ai\Tools\Services;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\Product;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryServicesTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Consulta o cadastro de serviços do tenant (products.is_service=true). '
            .'OBRIGATÓRIO para "quantos serviços existem?" ou "listar serviços". '
            .'Retorno: { total, showing, services[] }. '
            .'Não inclui mercadorias (is_service=false).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('services.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $activeOnly = $request->boolean('active_only', false);
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);

        $query = Product::query()->catalogServices();

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($activeOnly) {
            $query->where('status', 'active');
        }

        $total = (clone $query)->count();

        $query->select(['products.id', 'products.name', 'products.sku', 'products.status', 'products.sale_price']);
        StatusDefinitionJoin::addLabelSelect($query, EntityType::Product);

        $services = $query
            ->orderBy('name')
            ->limit($limit)
            ->get();

        return $this->json([
            'total' => $total,
            'showing' => $services->count(),
            'services' => $services->map(fn (Product $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'sku' => $service->sku,
                'status' => $service->status,
                'status_label' => $service->getAttribute('status_label') ?? $service->status,
                'sale_price' => $service->sale_price,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por nome ou código'),
            'active_only' => $schema->boolean()->description('Somente serviços ativos'),
            'limit' => $schema->integer()->description('Máximo de linhas (1-25)'),
        ];
    }
}
