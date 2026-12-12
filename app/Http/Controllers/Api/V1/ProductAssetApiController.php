<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\Product;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductAssetApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request, Product $product): AnonymousResourceCollection
    {
        $this->authorize('view', $product);

        $query = $product->assets()->orderBy('serial_number');

        if (filled($request->string('status')->toString())) {
            $query->where('status', $request->string('status')->toString());
        }

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, Product $product, string $asset): GenericModelResource
    {
        $this->authorize('view', $product);

        $model = $product->assets()->findOrFail($asset);

        return new GenericModelResource($model);
    }
}
