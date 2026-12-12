<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\ProductCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductCategoryApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex($request, ProductCategory::class, 'products.view', ['name']);
    }

    public function show(Request $request, ProductCategory $productCategory): GenericModelResource
    {
        return $this->simpleShow($request, $productCategory, 'products.view');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        return $this->simpleStore($request, ProductCategory::class, $data, 'products.create');
    }

    public function update(Request $request, ProductCategory $productCategory): GenericModelResource
    {
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:255']]);

        return $this->simpleUpdate($request, $productCategory, $data, 'products.update');
    }

    public function destroy(Request $request, ProductCategory $productCategory): JsonResponse
    {
        return $this->simpleDestroy($request, $productCategory, 'products.delete');
    }
}
