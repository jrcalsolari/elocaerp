<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Http\Resources\Api\V1\PartnerOriginResource;
use App\Models\PartnerOrigin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PartnerOriginApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('partners.view'), 403);

        $query = PartnerOrigin::query()->orderBy('name');

        if ($request->has('active')) {
            $query->where('active', $request->boolean('active'));
        }

        $this->applySearchFilter($query, $request->string('q')->toString() ?: null, ['name']);

        return PartnerOriginResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, PartnerOrigin $partnerOrigin): PartnerOriginResource
    {
        abort_unless($request->user()?->can('partners.view'), 403);

        return new PartnerOriginResource($partnerOrigin);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleStore($request, PartnerOrigin::class, $data, 'partners.create');
    }

    public function update(Request $request, PartnerOrigin $partnerOrigin): GenericModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleUpdate($request, $partnerOrigin, $data, 'partners.update');
    }

    public function destroy(Request $request, PartnerOrigin $partnerOrigin): JsonResponse
    {
        return $this->simpleDestroy($request, $partnerOrigin, 'partners.delete');
    }
}
