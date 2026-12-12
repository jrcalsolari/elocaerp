<?php

namespace App\Http\Controllers\Api\V1\Operation;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\Inspection;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InspectionApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        $query = Inspection::query()->latest();

        if (filled($request->string('status')->toString())) {
            $query->where('status', $request->string('status')->toString());
        }

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, Inspection $inspection): GenericModelResource
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        return new GenericModelResource($inspection);
    }
}
