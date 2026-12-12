<?php

namespace App\Ai\Tools;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CockpitToolDocs;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\Product;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryProductsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Consulta o cadastro de produtos/serviços do tenant (tabela products). '
            .'OBRIGATÓRIO para "quantos produtos existem?", "produtos no cadastro", "produtos ativos", "produtos de locação", "listar serviços". '
            .'Nunca invente o total — sempre chame esta tool. '
            .'Por padrão conta só mercadorias (is_service=false), alinhado à tela /products. '
            .'Para serviços use service_only=true. '
            .'Requer permissão products.view. '
            .'Retorno: { total, showing, products[] com id, name, sku, status, status_label (nome cadastrado; use este ao responder), rental_enabled, is_service }. '
            .'NÃO use para: produtos mais vendidos (GetTopSellingProductsTool), linhas de vendas por produto (QuerySaleProductsTool) nem saldo de estoque (GetStockSummaryTool).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('products.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $activeOnly = $request->boolean('active_only', false);
        $rentalOnly = $request->boolean('rental_only', false);
        $serviceOnly = $request->boolean('service_only', false);
        $includeServices = $request->boolean('include_services', false);
        $limit = min(max((int) ($request->integer('limit') ?: 10), 1), 25);

        $query = Product::query();

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($activeOnly) {
            $query->where('status', 'active');
        }

        if ($rentalOnly) {
            $query->where('rental_enabled', true);
        }

        if ($serviceOnly) {
            $query->where('is_service', true);
        } elseif (! $includeServices) {
            $query->catalogProducts();
        }

        $total = (clone $query)->count();

        $query->select(['products.id', 'products.name', 'products.sku', 'products.status', 'products.rental_enabled', 'products.is_service']);
        StatusDefinitionJoin::addLabelSelect($query, EntityType::Product);

        $products = $query
            ->orderBy('name')
            ->limit($limit)
            ->get();

        return $this->json([
            'total' => $total,
            'showing' => $products->count(),
            'products' => $products->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'status' => $product->status,
                'status_label' => $product->getAttribute('status_label') ?? $product->status,
                'rental_enabled' => (bool) $product->rental_enabled,
                'is_service' => (bool) $product->is_service,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description(CockpitToolDocs::PRODUCT_SEARCH),
            'active_only' => $schema->boolean()->description('true = somente produtos com status active. Padrão false.'),
            'rental_only' => $schema->boolean()->description('true = somente produtos com rental_enabled. Padrão false.'),
            'service_only' => $schema->boolean()->description('true = somente registros is_service (serviços, não mercadorias). Padrão false.'),
            'include_services' => $schema->boolean()->description('true = inclui mercadorias e serviços no total. Ignorado se service_only=true. Padrão false (só mercadorias, como /products).'),
            'limit' => $schema->integer()->description('Máximo de produtos na amostra (1–25, padrão 10). total sempre reflete o filtro completo.'),
        ];
    }
}
