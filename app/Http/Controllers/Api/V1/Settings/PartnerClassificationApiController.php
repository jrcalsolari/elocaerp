<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\Concerns\SimpleApiCrud;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\GenericModelResource;
use App\Http\Resources\Api\V1\PartnerClassificationResource;
use App\Models\PartnerClassification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PartnerClassificationApiController extends Controller
{
    use SimpleApiCrud;

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()?->can('partners.view'), 403);

        $query = PartnerClassification::query()->orderBy('name');

        if ($request->has('active')) {
            $query->where('active', $request->boolean('active'));
        }

        $this->applySearchFilter($query, $request->string('q')->toString() ?: null, ['name']);

        return PartnerClassificationResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(Request $request, PartnerClassification $partnerClassification): PartnerClassificationResource
    {
        abort_unless($request->user()?->can('partners.view'), 403);

        return new PartnerClassificationResource($partnerClassification);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleStore($request, PartnerClassification::class, $data, 'partners.create');
    }

    public function update(Request $request, PartnerClassification $partnerClassification): GenericModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        return $this->simpleUpdate($request, $partnerClassification, $data, 'partners.update');
    }

    public function destroy(Request $request, PartnerClassification $partnerClassification): JsonResponse
    {
        return $this->simpleDestroy($request, $partnerClassification, 'partners.delete');
    }
}
