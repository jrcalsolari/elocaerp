<?php

namespace App\Http\Controllers\Api\V1\Operation;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\OperationalCommitment;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OperationalCommitmentApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        $query = OperationalCommitment::query()->with(['product', 'asset'])->latest();

        if (filled($request->string('commitment_type')->toString())) {
            $query->where('commitment_type', $request->string('commitment_type')->toString());
        }

        if (filled($request->string('status')->toString())) {
            $query->where('status', $request->string('status')->toString());
        }

        if (filled($request->string('product_id')->toString())) {
            $query->where('product_id', $request->string('product_id')->toString());
        }

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, OperationalCommitment $operationalCommitment): GenericModelResource
    {
        abort_unless($request->user()?->can('commercial.documents.view'), 403);

        return new GenericModelResource($operationalCommitment->load(['product', 'asset']));
    }
}
