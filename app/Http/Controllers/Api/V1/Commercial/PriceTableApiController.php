<?php

namespace App\Http\Controllers\Api\V1\Commercial;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\PriceTable;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PriceTableApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        $query = PriceTable::query()->with('items')->latest();

        if (filled($request->string('purpose')->toString())) {
            $query->where('purpose', $request->string('purpose')->toString());
        }

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, PriceTable $priceTable): GenericModelResource
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        return new GenericModelResource($priceTable->load('items'));
    }
}
