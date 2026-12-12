<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\Api\V1\ProductResource;
use App\Models\Product;
use App\Services\Product\ProductService;
use App\Support\Api\Concerns\ResolvesApiPagination;
use App\Support\Http\HandlesModelDeletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductApiController extends Controller
{
    use HandlesModelDeletion;
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Product::class);

        $query = Product::query()->with('category');

        if ($request->has('is_service')) {
            $query->where('is_service', $request->boolean('is_service'));
        } else {
            $query->where('is_service', false);
        }

        if (filled($request->string('status')->toString())) {
            $query->where('status', $request->string('status')->toString());
        }

        if (filled($request->string('category_id')->toString())) {
            $query->where('category_id', $request->string('category_id')->toString());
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

    public function show(Product $product): ProductResource
    {
        $this->authorize('view', $product);

        return new ProductResource($product->load(['category', 'defaultTaxGroup']));
    }

    public function store(StoreProductRequest $request, ProductService $service): JsonResponse
    {
        $this->authorize('create', Product::class);

        return (new ProductResource($service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateProductRequest $request, Product $product, ProductService $service): ProductResource
    {
        $this->authorize('update', $product);

        return new ProductResource($service->update($product, $request->validated()));
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->authorize('delete', $product);

        return $this->deleteModelJson($product);
    }
}
