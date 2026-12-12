<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreEmployeePartnerRequest;
use App\Http\Requests\Partner\Role\UpdateEmployeePartnerRequest;
use App\Http\Resources\Api\V1\PartnerResource;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Http\JsonResponse;

class EmployeePartnerController extends BasePartnerRoleApiController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Employee;
    }

    public function store(StoreEmployeePartnerRequest $request, PartnerService $service): JsonResponse
    {
        return $this->storeRole($request, $service);
    }

    public function update(UpdateEmployeePartnerRequest $request, Partner $partner, PartnerService $service): PartnerResource
    {
        return $this->updateRole($request, $partner, $service);
    }
}
