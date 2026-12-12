<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Partner\StorePartnerRequest;
use App\Http\Requests\Partner\UpdatePartnerRequest;
use App\Http\Resources\Api\V1\PartnerResource;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PartnerController extends Controller
{
    use HandlesModelDeletion;

    public function index(Request $request, PartnerService $service): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Partner::class);

        $perPage = min((int) $request->integer('per_page', 15), 100);

        $query = $service->applyApiListFilters(
            $service->queryAll(),
            $request->string('q')->toString() ?: null,
            $request->string('status')->toString() ?: null,
        );

        ListQuery::applySort(
            $query,
            $request,
            ['name', 'email', 'document', 'phone', 'status', 'created_at'],
            'name',
            'asc',
        );

        return PartnerResource::collection(
            $query->paginate($perPage),
        );
    }

    public function show(Partner $partner): PartnerResource
    {
        $this->authorize('view', $partner);

        return new PartnerResource($this->loadPartnerRelations($partner));
    }

    public function store(StorePartnerRequest $request, PartnerService $service): JsonResponse
    {
        $this->authorize('create', Partner::class);

        $partner = $service->create($request->validated());

        return (new PartnerResource($this->loadPartnerRelations($partner)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdatePartnerRequest $request, Partner $partner, PartnerService $service): PartnerResource
    {
        $this->authorize('update', $partner);

        $partner = $service->update($partner, $request->validated());

        return new PartnerResource($this->loadPartnerRelations($partner));
    }

    public function destroy(Partner $partner): JsonResponse
    {
        $this->authorize('delete', $partner);

        return $this->deleteModelJson($partner);
    }

    protected function loadPartnerRelations(Partner $partner): Partner
    {
        return $partner->load(['contacts', 'addresses', 'bankAccounts', 'roles']);
    }
}
