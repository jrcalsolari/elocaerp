<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreRepresentativePartnerRequest;
use App\Http\Requests\Partner\Role\UpdateRepresentativePartnerRequest;
use App\Http\Resources\Api\V1\PartnerResource;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Http\JsonResponse;

class RepresentativePartnerController extends BasePartnerRoleApiController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Representative;
    }

    public function store(StoreRepresentativePartnerRequest $request, PartnerService $service): JsonResponse
    {
        return $this->storeRole($request, $service);
    }

    public function update(UpdateRepresentativePartnerRequest $request, Partner $partner, PartnerService $service): PartnerResource
    {
        return $this->updateRole($request, $partner, $service);
    }
}
