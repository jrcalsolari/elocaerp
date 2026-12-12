<?php

namespace App\Ai\Tools\Services;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\Product;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupServicesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Busca serviços por nome ou código. Retorna { count, services[] com id, name, sku, status }. '
            .'Use para resolver service_id antes de update/delete ou verificar duplicata de código.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('services.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return $this->json(['error' => 'Informe um termo de busca.']);
        }

        $services = Product::query()
            ->catalogServices()
            ->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            })
            ->limit(10)
            ->select(['products.id', 'products.name', 'products.sku', 'products.status', 'products.sale_price'])
            ->tap(fn ($query) => StatusDefinitionJoin::addLabelSelect($query, EntityType::Product))
            ->get();

        return $this->json([
            'count' => $services->count(),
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
            'search' => $schema->string()->description('Nome ou código do serviço')->required(),
        ];
    }
}
