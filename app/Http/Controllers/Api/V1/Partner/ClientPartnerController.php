<?php

namespace App\Http\Controllers\Api\V1\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreClientPartnerRequest;
use App\Http\Requests\Partner\Role\UpdateClientPartnerRequest;
use App\Http\Resources\Api\V1\PartnerResource;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Http\JsonResponse;

class ClientPartnerController extends BasePartnerRoleApiController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Client;
    }

    public function store(StoreClientPartnerRequest $request, PartnerService $service): JsonResponse
    {
        return $this->storeRole($request, $service);
    }

    public function update(UpdateClientPartnerRequest $request, Partner $partner, PartnerService $service): PartnerResource
    {
        return $this->updateRole($request, $partner, $service);
    }
}
