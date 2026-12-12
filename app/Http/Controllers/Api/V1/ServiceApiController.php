<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Service\StoreServiceRequest;
use App\Http\Requests\Service\UpdateServiceRequest;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Product;
use App\Services\Product\ProductService;
use App\Support\Api\Concerns\ResolvesApiPagination;
use App\Support\Http\HandlesModelDeletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServiceApiController extends Controller
{
    use HandlesModelDeletion;
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Product::class);

        $query = Product::query()->where('is_service', true)->with('category');

        if (filled($request->string('status')->toString())) {
            $query->where('status', $request->string('status')->toString());
        }

        $this->applySearchFilter(
            $query,
            $request->string('q')->toString() ?: null,
            ['name', 'sku'],
        );

        $this->applyApiListSort(
            $request,
            $query,
            ['name', 'sku', 'sale_price', 'status', 'created_at'],
            'name',
            'asc',
        );

        return ProductResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Product $service): ProductResource
    {
        abort_unless($service->is_service, 404);
        $this->authorize('view', $service);

        return new ProductResource($service->load(['category', 'defaultTaxGroup']));
    }

    public function store(StoreServiceRequest $request, ProductService $productService): JsonResponse
    {
        $this->authorize('create', Product::class);

        return (new ProductResource($productService->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateServiceRequest $request, Product $service, ProductService $productService): ProductResource
    {
        abort_unless($service->is_service, 404);
        $this->authorize('update', $service);

        return new ProductResource($productService->update($service, $request->validated()));
    }

    public function destroy(Product $service): JsonResponse
    {
        abort_unless($service->is_service, 404);
        $this->authorize('delete', $service);

        return $this->deleteModelJson($service);
    }
}
