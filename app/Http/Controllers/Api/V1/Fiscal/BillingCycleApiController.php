<?php

namespace App\Http\Controllers\Api\V1\Fiscal;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\BillingCycle;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BillingCycleApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('fiscal.documents.view'), 403);

        $query = BillingCycle::query()->latest();

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, BillingCycle $billingCycle): GenericModelResource
    {
        abort_unless($request->user()?->can('fiscal.documents.view'), 403);

        return new GenericModelResource($billingCycle);
    }
}
