<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreLeadPartnerRequest;
use App\Http\Requests\Partner\Role\UpdateLeadPartnerRequest;
use App\Http\Resources\Api\V1\PartnerResource;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Http\JsonResponse;

class LeadPartnerController extends BasePartnerRoleApiController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Lead;
    }

    public function store(StoreLeadPartnerRequest $request, PartnerService $service): JsonResponse
    {
        return $this->storeRole($request, $service);
    }

    public function update(UpdateLeadPartnerRequest $request, Partner $partner, PartnerService $service): PartnerResource
    {
        return $this->updateRole($request, $partner, $service);
    }
}
