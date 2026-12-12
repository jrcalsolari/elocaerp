<?php

namespace App\Http\Controllers\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreCarrierPartnerRequest;
use App\Http\Requests\Partner\Role\UpdateCarrierPartnerRequest;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Http\RedirectResponse;

class CarrierPartnerController extends BasePartnerRoleController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Carrier;
    }

    public function store(StoreCarrierPartnerRequest $request, PartnerService $service): RedirectResponse
    {
        return $this->performStore($request, $service);
    }

    public function update(UpdateCarrierPartnerRequest $request, Partner $partner, PartnerService $service): RedirectResponse
    {
        return $this->performUpdate($request, $partner, $service);
    }
}
