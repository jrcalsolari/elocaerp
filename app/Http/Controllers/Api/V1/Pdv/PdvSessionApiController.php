<?php

namespace App\Http\Controllers\Api\V1\Pdv;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Models\PdvCashSession;
use App\Support\Api\Concerns\ResolvesApiPagination;
use App\Support\Organization\LocationAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PdvSessionApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('pdv.open'), 403);

        $query = PdvCashSession::query()->with(['register'])->latest();

        $this->scopeToOwnSessionsUnlessFullAccess($request, $query);

        if (filled($request->string('status')->toString())) {
            $query->where('status', $request->string('status')->toString());
        }

        return GenericModelResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, PdvCashSession $pdvSession): GenericModelResource
    {
        abort_unless($request->user()?->can('pdv.open'), 403);

        $access = LocationAccess::resolveForAuthenticatedUser();
        $access->assertCanAccessBranch($pdvSession->branch_id);

        if (! $access->hasFullAccess() && $pdvSession->opened_by !== $request->user()?->id) {
            abort(403);
        }

        return new GenericModelResource($pdvSession->load(['register']));
    }

    /**
     * @param  Builder<PdvCashSession>  $query
     */
    private function scopeToOwnSessionsUnlessFullAccess(Request $request, $query): void
    {
        $access = LocationAccess::resolveForAuthenticatedUser();
        $access->constrainBranchColumn($query);

        if (! $access->hasFullAccess()) {
            $query->where('opened_by', $request->user()?->id);
        }
    }
}
