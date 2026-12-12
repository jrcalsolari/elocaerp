<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreSupplierPartnerRequest;
use App\Http\Requests\Partner\Role\UpdateSupplierPartnerRequest;
use App\Http\Resources\Api\V1\PartnerResource;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Http\JsonResponse;

class SupplierPartnerController extends BasePartnerRoleApiController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Supplier;
    }

    public function store(StoreSupplierPartnerRequest $request, PartnerService $service): JsonResponse
    {
        return $this->storeRole($request, $service);
    }

    public function update(UpdateSupplierPartnerRequest $request, Partner $partner, PartnerService $service): PartnerResource
    {
        return $this->updateRole($request, $partner, $service);
    }
}
