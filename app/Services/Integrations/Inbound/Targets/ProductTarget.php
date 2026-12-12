<?php

namespace App\Services\Integrations\Inbound\Targets;

use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\Product;
use App\Services\Product\ProductService;
use Illuminate\Database\Eloquent\Model;

class ProductTarget extends AbstractInboundTarget
{
    public function key(): string
    {
        return 'product';
    }

    public function label(): string
    {
        return 'Produto';
    }

    public function icon(): string
    {
        return 'box';
    }

    public function group(): string
    {
        return 'Cadastros';
    }

    public function description(): string
    {
        return 'Catálogo vindo de PIM, marketplace ou loja virtual.';
    }

    public function modelClass(): string
    {
        return Product::class;
    }

    public function table(): string
    {
        return 'products';
    }

    public function children(): array
    {
        return [
            'variants' => ['label' => 'Variações', 'table' => 'product_variants'],
            'suppliers' => ['label' => 'Fornecedores do produto', 'table' => 'product_suppliers'],
        ];
    }

    public function essentialFields(): array
    {
        return ['sku', 'gtin', 'name', 'sale_price', 'cost_price', 'unit'];
    }

    public function hiddenFields(): array
    {
        return [...parent::hiddenFields(), 'is_service', 'field_catalog', 'bom_items'];
    }

    public function defaults(): array
    {
        return ['control_mode' => ControlMode::QuantityTracked->value];
    }

    public function forcedValues(): array
    {
        return ['is_service' => false];
    }

    public function storeRequest(): string
    {
        return StoreProductRequest::class;
    }

    public function updateRequest(): string
    {
        return UpdateProductRequest::class;
    }

    public function updateRouteParameter(): ?string
    {
        return 'product';
    }

    public function create(array $data): Model
    {
        return app(ProductService::class)->create($data);
    }

    public function update(Model $record, array $data): Model
    {
        /** @var Product $record */
        return app(ProductService::class)->update($record, $data);
    }

    protected function statusEntityType(): ?EntityType
    {
        return EntityType::Product;
    }

    public function indexRoute(): ?string
    {
        return 'products.index';
    }

    public function permission(): string
    {
        return 'products.create';
    }
}
