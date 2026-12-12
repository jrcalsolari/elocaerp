<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\ProductUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductUnitApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->simpleIndex($request, ProductUnit::class, 'products.view', ['name', 'abbreviation']);
    }

    public function show(Request $request, ProductUnit $productUnit): GenericModelResource
    {
        return $this->simpleShow($request, $productUnit, 'products.view');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'abbreviation' => ['nullable', 'string', 'max:20'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleStore($request, ProductUnit::class, $data, 'products.create');
    }

    public function update(Request $request, ProductUnit $productUnit): GenericModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'abbreviation' => ['nullable', 'string', 'max:20'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleUpdate($request, $productUnit, $data, 'products.update');
    }

    public function destroy(Request $request, ProductUnit $productUnit): JsonResponse
    {
        return $this->simpleDestroy($request, $productUnit, 'products.delete');
    }
}
