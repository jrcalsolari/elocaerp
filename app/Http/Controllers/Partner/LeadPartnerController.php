<?php

namespace App\Http\Controllers\Partner;

use App\Enums\PartnerRoleKind;
use App\Http\Requests\Partner\Role\StoreLeadPartnerRequest;
use App\Http\Requests\Partner\Role\UpdateLeadPartnerRequest;
use App\Models\Partner;
use App\Services\Partner\PartnerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LeadPartnerController extends BasePartnerRoleController
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Lead;
    }

    public function store(StoreLeadPartnerRequest $request, PartnerService $service): RedirectResponse
    {
        return $this->performStore($request, $service);
    }

    public function update(UpdateLeadPartnerRequest $request, Partner $partner, PartnerService $service): RedirectResponse
    {
        return $this->performUpdate($request, $partner, $service);
    }

    public function convertToClient(Request $request, Partner $partner, PartnerService $service): RedirectResponse
    {
        $this->authorize('update', $partner);
        $this->ensurePartnerHasRole($partner);

        $service->convertLeadToClient($partner);

        return $this->roleIndexRedirect($request)
            ->with('success', 'Lead tornado cliente. O cadastro não foi duplicado.');
    }
}
