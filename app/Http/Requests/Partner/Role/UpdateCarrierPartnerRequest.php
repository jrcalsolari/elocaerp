<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\PartnerRoleKind;

class UpdateCarrierPartnerRequest extends UpdatePartnerRoleRequest
{
    protected function roleKind(): PartnerRoleKind
    {
        return PartnerRoleKind::Carrier;
    }
}
