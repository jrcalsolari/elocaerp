<?php

namespace App\Http\Controllers\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreClientPartnerRequest;
use App\Http\Requests\Partner\Role\UpdateClientPartnerRequest;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Http\RedirectResponse;

class ClientPartnerController extends BasePartnerRoleController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Client;
    }

    public function store(StoreClientPartnerRequest $request, PartnerService $service): RedirectResponse
    {
        return $this->performStore($request, $service);
    }

    public function update(UpdateClientPartnerRequest $request, Partner $partner, PartnerService $service): RedirectResponse
    {
        return $this->performUpdate($request, $partner, $service);
    }
}
