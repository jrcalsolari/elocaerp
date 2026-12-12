<?php

namespace App\Http\Controllers\Api\V1\Operation;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\Shipment;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShipmentApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        $query = Shipment::query()->with(['items', 'warehouse', 'commercialDocument'])->latest();

        if (filled($request->string('status')->toString())) {
            $query->where('status', $request->string('status')->toString());
        }

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, Shipment $shipment): GenericModelResource
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        return new GenericModelResource($shipment->load(['items', 'warehouse', 'commercialDocument']));
    }
}
