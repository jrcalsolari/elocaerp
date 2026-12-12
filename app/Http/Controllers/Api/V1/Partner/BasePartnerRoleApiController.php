<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PartnerResource;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

abstract class BasePartnerRoleApiController extends Controller
{
    use HandlesModelDeletion;

    abstract protected function roleKind(): PartnerRoleKind;

    public function index(Request $request, PartnerService $service): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Partner::class);

        $perPage = min((int) $request->integer('per_page', 15), 100);

        $query = $service->applyApiListFilters(
            $service->queryForRole($this->roleKind()),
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
        $this->ensurePartnerHasRole($partner);

        return new PartnerResource($this->loadPartnerRelations($partner));
    }

    protected function storeRole(FormRequest $request, PartnerService $service): JsonResponse
    {
        $this->authorize('create', Partner::class);

        $partner = $service->create($request->validated());

        return (new PartnerResource($this->loadPartnerRelations($partner)))
            ->response()
            ->setStatusCode(201);
    }

    protected function updateRole(FormRequest $request, Partner $partner, PartnerService $service): PartnerResource
    {
        $this->authorize('update', $partner);
        $this->ensurePartnerHasRole($partner);

        $partner = $service->update($partner, $request->validated());

        return new PartnerResource($this->loadPartnerRelations($partner));
    }

    public function destroy(Partner $partner): JsonResponse
    {
        $this->authorize('delete', $partner);
        $this->ensurePartnerHasRole($partner);

        return $this->deleteModelJson($partner);
    }

    protected function ensurePartnerHasRole(Partner $partner): void
    {
        abort_unless($partner->{$this->roleKind()->flagColumn()}, 404);
    }

    protected function loadPartnerRelations(Partner $partner): Partner
    {
        return $partner->load(['contacts', 'addresses', 'bankAccounts', 'roles']);
    }
}
