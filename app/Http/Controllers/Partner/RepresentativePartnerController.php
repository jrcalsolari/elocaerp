<?php

namespace App\Http\Controllers\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreRepresentativePartnerRequest;
use App\Http\Requests\Partner\Role\UpdateRepresentativePartnerRequest;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Http\RedirectResponse;

class RepresentativePartnerController extends BasePartnerRoleController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Representative;
    }

    public function store(StoreRepresentativePartnerRequest $request, PartnerService $service): RedirectResponse
    {
        return $this->performStore($request, $service);
    }

    public function update(UpdateRepresentativePartnerRequest $request, Partner $partner, PartnerService $service): RedirectResponse
    {
        return $this->performUpdate($request, $partner, $service);
    }
}
