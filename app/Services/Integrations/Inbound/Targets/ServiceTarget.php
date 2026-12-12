<?php

namespace App\Services\Integrations\Inbound\Targets;

use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Http\Requests\Service\StoreServiceRequest;
use App\Http\Requests\Service\UpdateServiceRequest;
use App\Models\Product;
use App\Services\Product\ProductService;
use Illuminate\Database\Eloquent\Model;

class ServiceTarget extends AbstractInboundTarget
{
    public function key(): string
    {
        return 'service';
    }

    public function label(): string
    {
        return 'Serviço';
    }

    public function icon(): string
    {
        return 'screwdriver-wrench';
    }

    public function group(): string
    {
        return 'Cadastros';
    }

    public function description(): string
    {
        return 'Serviços prestados, sincronizados de outro catálogo.';
    }

    public function modelClass(): string
    {
        return Product::class;
    }

    public function table(): string
    {
        return 'products';
    }

    public function essentialFields(): array
    {
        return ['sku', 'name', 'sale_price', 'description'];
    }

    public function hiddenFields(): array
    {
        return [...parent::hiddenFields(), 'is_service', 'control_mode'];
    }

    public function forcedValues(): array
    {
        return ['is_service' => true, 'control_mode' => ControlMode::Service->value];
    }

    public function storeRequest(): string
    {
        return StoreServiceRequest::class;
    }

    public function updateRequest(): string
    {
        return UpdateServiceRequest::class;
    }

    public function updateRouteParameter(): ?string
    {
        return 'service';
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
        return 'services.index';
    }

    public function permission(): string
    {
        return 'services.create';
    }
}
