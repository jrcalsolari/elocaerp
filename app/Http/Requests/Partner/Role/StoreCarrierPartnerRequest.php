<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class StoreCarrierPartnerRequest extends StorePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Carrier;
    }
}
